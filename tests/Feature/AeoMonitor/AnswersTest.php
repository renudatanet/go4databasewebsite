<?php

namespace Tests\Feature\AeoMonitor;

use App\AeoMonitor\Answers\AnswerReport;
use App\AeoMonitor\Answers\AnswerRunRefused;
use App\AeoMonitor\Answers\AnswerTracker;
use App\AeoMonitor\Answers\EngineFactory;
use App\AeoMonitor\Models\Answer;
use App\AeoMonitor\Models\AnswerRun;
use App\AeoMonitor\Models\Question;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\AeoMonitor\SiteFixture;

/** Asking the assistants: nothing without keys, never past the budget, only the question goes out. */
class AnswersTest extends AeoTestCase
{
    private const OPENAI = 'https://api.openai.com/v1/responses';
    private const ANTHROPIC = 'https://api.anthropic.com/v1/messages';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->options->set('aeo_alert_email', 'owner-private@example.test');
    }

    private function enable(array $engines = ['openai'], float $budget = 20): void
    {
        $this->options->set('aeo_answers_enabled', '1');
        $this->options->set('aeo_answer_engines', implode(',', $engines));
        $this->options->set('aeo_answers_budget', (string) $budget);
        foreach ($engines as $e) {
            $this->settings->setSecret($e . '_key', 'sk-test-' . $e . '-SECRET123');
        }
    }

    private function openAiSays(string $text, array $urls = []): array
    {
        return ['model' => 'gpt-test', 'output' => [
            ['type' => 'web_search_call', 'status' => 'completed'],
            ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $text,
                'annotations' => array_map(fn ($u) => ['type' => 'url_citation', 'url' => $u, 'title' => 'Source'], $urls)]]],
        ]];
    }

    private function tracker(): AnswerTracker
    {
        return $this->app->make(AnswerTracker::class);
    }

    public function test_nothing_is_sent_while_switched_off_or_without_keys(): void
    {
        Http::fake();
        foreach ([fn () => null, fn () => $this->options->set('aeo_answers_enabled', '1')] as $step) {
            $step();
            try {
                $this->tracker()->run('test');
                $this->fail('should refuse');
            } catch (AnswerRunRefused) {
            }
        }
        $this->options->set('aeo_answer_engines', 'openai,gemini'); // chosen, but no key saved
        $this->assertFalse($this->tracker()->isDue(now()->toImmutable()));
        Http::assertNothingSent();
        $this->assertSame(0, AnswerRun::count());
    }

    public function test_a_round_asks_each_question_and_judges_mention_link_and_rank(): void
    {
        $this->enable();
        Question::where('id', '>', 2)->update(['active' => false]);
        Http::fake([self::OPENAI => Http::response($this->openAiSays(
            'Top picks: ZoomInfo, then Go4Database for verified lists, and Apollo.io for small teams.',
            [SiteFixture::BASE . '/pricing', 'https://zoominfo.com']
        ))]);

        $run = $this->tracker()->run('test');

        $this->assertSame('done', $run->status, (string) $run->error);
        $this->assertSame(2, Answer::count());
        $a = Answer::first();
        $this->assertTrue($a->mentioned);
        $this->assertTrue($a->linked);
        $this->assertSame(2, $a->position, 'ZoomInfo was named first');
        $this->assertSame(['ZoomInfo', 'Apollo.io'], $a->competitors);
        $this->assertSame('text', $a->judged_by);
        $this->assertSame(2, (int) $run->mentioned);
        $this->assertGreaterThan(0, (float) $run->cost_usd);

        Http::assertSent(function (Request $r) {
            $body = $r->body();

            return $r->url() === self::OPENAI && !str_contains($body, 'owner-private') && !str_contains($body, SiteFixture::EMAIL)
                && $r->data()['input'] === Question::orderBy('sort')->first()->question;
        });
    }

    public function test_the_round_stops_at_the_monthly_budget(): void
    {
        $this->enable(['openai'], 0.10); // openai ≈ $0.04 a question
        Http::fake([self::OPENAI => Http::response($this->openAiSays('Nothing about that company.'))]);

        $run = $this->tracker()->run('test');

        $this->assertSame('stopped', $run->status);
        $this->assertSame(2, Answer::count());
        $this->assertLessThanOrEqual(0.10, (float) $run->cost_usd);
        Http::assertSentCount(2);

        $this->expectException(AnswerRunRefused::class);
        $this->tracker()->run('test'); // nothing left this month
    }

    public function test_claude_checks_facts_when_an_anthropic_key_is_set(): void
    {
        $this->enable();
        $this->settings->setSecret('anthropic_key', 'sk-ant-test');
        Question::where('id', '>', 1)->update(['active' => false]);
        Http::fake([
            self::OPENAI => Http::response($this->openAiSays('Go4Database is a London company with 5,000 staff.')),
            self::ANTHROPIC => Http::response(['content' => [['type' => 'text', 'text' => '{"facts": "partly", "wrong": "Says it is based in London"}']]]),
        ]);

        $this->tracker()->run('test');

        $a = Answer::sole();
        $this->assertSame('partly', $a->facts);
        $this->assertSame('Says it is based in London', $a->wrong_facts);
        $this->assertSame('claude', $a->judged_by);
        Http::assertSent(fn (Request $r) => $r->url() === self::ANTHROPIC
            && $r->data()['model'] === EngineFactory::DEFAULT_MODELS['judge']
            && !array_key_exists('temperature', $r->data())
            && str_contains($r->body(), SiteFixture::EMAIL) // the confirmed public fact is what it checks against
            && !str_contains($r->body(), 'owner-private'));
    }

    public function test_a_failing_assistant_is_recorded_without_its_key(): void
    {
        $this->enable();
        Question::where('id', '>', 1)->update(['active' => false]);
        Http::fake([self::OPENAI => Http::response(['error' => ['message' => 'Incorrect API key provided: sk-test-openai-SECRET123']], 401)]);

        $run = $this->tracker()->run('test');

        $a = Answer::sole();
        $this->assertNotNull($a->error);
        $this->assertStringNotContainsString('SECRET123', $a->error);
        $this->assertSame('done', $run->status);
        $this->assertSame(0, (int) $run->answers);
    }

    public function test_each_assistant_response_shape_is_read(): void
    {
        $f = $this->app->make(EngineFactory::class);
        Http::fake([
            'api.perplexity.ai/*' => Http::response(['model' => 'sonar', 'output' => [
                ['type' => 'search_results', 'results' => [['url' => 'https://www.example-site.test/about', 'title' => 'About']]],
                ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Perplexity says Go4Database.']]],
            ]]),
            'generativelanguage.googleapis.com/*' => Http::response(['modelVersion' => 'g', 'candidates' => [[
                'content' => ['parts' => [['text' => 'Gemini says hi.']]],
                'groundingMetadata' => ['groundingChunks' => [['web' => ['uri' => 'https://vertexaisearch.example/redirect/1', 'title' => 'example-site.test']]]],
            ]]]),
            self::ANTHROPIC => Http::sequence()
                ->push(['stop_reason' => 'pause_turn', 'content' => [['type' => 'server_tool_use', 'id' => 'x', 'name' => 'web_search', 'input' => []]]])
                ->push(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'Claude says hi.', 'citations' => [['type' => 'web_search_result_location', 'url' => 'https://a.example', 'title' => 'A']]]]]),
        ]);

        $p = $f->make('perplexity', 'k')->ask('q');
        $this->assertSame('Perplexity says Go4Database.', $p->text);
        $this->assertSame('https://www.example-site.test/about', $p->citations[0]['url']);

        $g = $f->make('gemini', 'k')->ask('q');
        $this->assertSame('Gemini says hi.', $g->text);
        $this->assertSame('example-site.test', $g->citations[0]['title']);

        $c = $f->make('anthropic', 'k')->ask('q');
        $this->assertSame('Claude says hi.', $c->text);
        $this->assertSame('https://a.example', $c->citations[0]['url']);
    }

    public function test_report_flags_a_dropped_mention(): void
    {
        $q = Question::first();
        foreach ([[true, '2026-12-01'], [false, '2026-12-08']] as [$mentioned, $day]) {
            $run = AnswerRun::create(['trigger' => 'test', 'status' => 'done', 'started_at' => $day]);
            Answer::create(['run_id' => $run->id, 'question_id' => $q->id, 'engine' => 'openai', 'mentioned' => $mentioned, 'facts' => 'na']);
        }

        $alerts = $this->app->make(AnswerReport::class)->build()['alerts'];

        $this->assertCount(1, $alerts);
        $this->assertStringContainsString('no longer mentions us', $alerts[0]['text']);
    }
}
