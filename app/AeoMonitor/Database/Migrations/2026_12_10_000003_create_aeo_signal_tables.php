<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** AEO Monitor, phase 4: daily numbers from the access log, GA4 and Search Console. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aeo_signals', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('source', 20);   // crawler | ga4 | gsc
            $table->string('name', 80);     // e.g. GPTBot, ChatGPT, clicks
            $table->unsignedInteger('value')->default(0);
            $table->timestamps();
            $table->unique(['day', 'source', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aeo_signals');
    }
};
