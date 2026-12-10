<?php

namespace Tests\Feature\AeoMonitor;

use App\AeoMonitor\Answers\AnswerTracker;
use App\AeoMonitor\Models\Question;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** Tester: the budget is enforced on estimates, one estimate per question and engine. */
class TesterAnswersTest extends AeoTestCase
{
    public function test_one_estimated_anthropic_call_can_be_several_billed_requests(): void
    {
        Http::preventStrayRequests();
        Question::query()->update(['active' => false]);
        Question::query()->first()->update(['active' => true]);
        $this->options->set('aeo_answers_enabled', '1');
        $this->options->set('aeo_answer_engines', 'anthropic');
        $this->options->set('aeo_answers_budget', '0.20');
        $this->settings->setSecret('anthropic_key', 'sk-ant-test');

        $calls = 0;
        Http::fake(['https://api.anthropic.com/v1/messages' => function (Request $r) use (&$calls) {
            $calls++;
            $isJudge = isset($r->data()['system']);

            return Http::response($isJudge
                ? ['content' => [['type' => 'text', 'text' => '{"facts":"yes","wrong":""}']]]
                : ['stop_reason' => 'pause_turn', 'content' => [['type' => 'server_tool_use', 'name' => 'web_search'], ['type' => 'text', 'text' => 'Go4Database is a B2B data provider.']]]);
        }]);

        $run = $this->app->make(AnswerTracker::class)->run('test');

        // One question = at most 2 Claude requests (each at most 3 searches) + the judge,
        // and the estimate charged for it covers that worst case.
        $this->assertSame(3, $calls);
        $this->assertSame('done', $run->status);
        $this->assertEqualsWithDelta(0.16, (float) $run->cost_usd, 0.0001);
        Http::assertSent(fn (Request $r) => !isset($r->data()['system']) && $r->data()['tools'][0]['max_uses'] === 3);
    }
}
