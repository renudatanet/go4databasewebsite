<?php

namespace App\AeoMonitor\Contracts;

use App\AeoMonitor\Answers\EngineAnswer;

/** An AI assistant asked a question with live web search, as a person would ask it. */
interface AnswerEngine
{
    /** "openai", "perplexity", "gemini" or "anthropic". */
    public function key(): string;

    public function model(): string;

    /** @throws \App\AeoMonitor\Answers\EngineException */
    public function ask(string $question): EngineAnswer;
}
