<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** AEO Monitor, phases 1 and 2: check runs, issues, page changes and applied fixes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aeo_runs', function (Blueprint $table) {
            $table->id();
            $table->string('trigger', 20);
            $table->string('status', 20)->default('running');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->unsignedSmallInteger('critical')->default(0);
            $table->unsignedSmallInteger('warning')->default(0);
            $table->unsignedSmallInteger('info')->default(0);
            $table->unsignedSmallInteger('new_issues')->default(0);
            $table->unsignedSmallInteger('resolved_issues')->default(0);
            $table->unsignedSmallInteger('changes')->default(0);
            $table->unsignedSmallInteger('pages_checked')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();
            $table->index('started_at');
        });

        Schema::create('aeo_issues', function (Blueprint $table) {
            $table->id();
            $table->char('fingerprint', 64)->unique();
            $table->string('check_key', 40);
            $table->string('subject', 120);
            $table->string('severity', 10);
            $table->string('page', 255)->nullable();
            $table->string('title', 255);
            $table->text('details');
            $table->text('why');
            $table->text('how');
            $table->string('admin_route', 120)->nullable();
            $table->text('admin_params')->nullable();
            $table->string('fix_key', 40)->nullable();
            $table->text('fix_context')->nullable();
            $table->string('status', 12)->default('open');
            $table->unsignedInteger('streak')->default(1);
            $table->unsignedInteger('reopened')->default(0);
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('muted_at')->nullable();
            $table->string('muted_reason', 255)->nullable();
            $table->unsignedBigInteger('muted_by')->nullable();
            $table->unsignedBigInteger('first_run_id')->nullable();
            $table->unsignedBigInteger('last_run_id')->nullable();
            $table->timestamps();
            $table->index(['status', 'severity']);
        });

        Schema::create('aeo_page_states', function (Blueprint $table) {
            $table->id();
            $table->string('path', 255)->unique();
            $table->text('signature');
            $table->char('hash', 64);
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('aeo_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('run_id')->nullable();
            $table->string('path', 255);
            $table->string('field', 30);
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index('created_at');
        });

        Schema::create('aeo_fixes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('issue_id')->nullable();
            $table->string('target_type', 30);
            $table->string('target_key', 190);
            $table->string('target_column', 60);
            $table->string('label', 255);
            $table->longText('old_value')->nullable();
            $table->longText('new_value');
            $table->unsignedBigInteger('applied_by')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->unsignedBigInteger('undone_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aeo_fixes');
        Schema::dropIfExists('aeo_changes');
        Schema::dropIfExists('aeo_page_states');
        Schema::dropIfExists('aeo_issues');
        Schema::dropIfExists('aeo_runs');
    }
};
