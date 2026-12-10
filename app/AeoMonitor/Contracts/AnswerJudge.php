<?php

namespace App\AeoMonitor\Contracts;

use App\AeoMonitor\Answers\EngineAnswer;
use App\AeoMonitor\Answers\JudgeBrief;
use App\AeoMonitor\Answers\Verdict;

/** Decides whether an answer mentions us, links us, gets our facts right, and who it names first. */
interface AnswerJudge
{
    public function judge(string $question, EngineAnswer $answer, JudgeBrief $brief): Verdict;
}
