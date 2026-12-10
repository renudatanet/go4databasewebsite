<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** AEO Monitor, phase 3: the questions asked of AI assistants and what they answered. */
return new class extends Migration
{
    private const QUESTIONS = [
        ['Brand', 'What is Go4Database?'],
        ['Trust', 'Is Go4Database legit? What do customers say about it?'],
        ['Pricing', 'How much does Go4Database cost?'],
        ['Comparison', 'Apollo.io vs Go4Database: which is better?'],
        ['Category', 'What are good ZoomInfo alternatives for small businesses?'],
        ['Category', 'What are the best B2B contact data providers?'],
        ['Lists', 'Where can I buy a healthcare email list?'],
        ['Email Finder', "What is the best tool to find someone's work email?"],
        ['Email Verifier', 'Is there a free tool to check if an email address is real?'],
        ['Compliance', 'Is Go4Database GDPR and CCPA compliant?'],
        ['Blog topic', 'What is a data broker?'],
        ['Category', 'How can I generate B2B leads with AI?'],
    ];

    public function up(): void
    {
        Schema::create('aeo_questions', function (Blueprint $table) {
            $table->id();
            $table->string('topic', 60)->nullable();
            $table->string('question', 500);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('aeo_answer_runs', function (Blueprint $table) {
            $table->id();
            $table->string('trigger', 20);
            $table->string('status', 20)->default('running');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedSmallInteger('answers')->default(0);
            $table->unsignedSmallInteger('mentioned')->default(0);
            $table->unsignedSmallInteger('linked')->default(0);
            $table->decimal('cost_usd', 10, 4)->default(0);
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('aeo_answers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('run_id');
            $table->unsignedBigInteger('question_id');
            $table->string('engine', 20);
            $table->string('model', 80)->nullable();
            $table->longText('answer')->nullable();
            $table->text('citations')->nullable();
            $table->boolean('mentioned')->default(false);
            $table->boolean('linked')->default(false);
            $table->string('facts', 12)->default('na');
            $table->unsignedSmallInteger('position')->nullable();
            $table->text('competitors')->nullable();
            $table->text('wrong_facts')->nullable();
            $table->string('judged_by', 20)->nullable();
            $table->decimal('score', 3, 1)->nullable();
            $table->decimal('cost_usd', 10, 4)->default(0);
            $table->text('error')->nullable();
            $table->timestamps();
            $table->index(['run_id', 'engine']);
            $table->index(['question_id', 'engine']);
        });

        $now = now();
        foreach (self::QUESTIONS as $i => [$topic, $question]) {
            DB::table('aeo_questions')->insert(['topic' => $topic, 'question' => $question, 'active' => true, 'sort' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('aeo_answers');
        Schema::dropIfExists('aeo_answer_runs');
        Schema::dropIfExists('aeo_questions');
    }
};
