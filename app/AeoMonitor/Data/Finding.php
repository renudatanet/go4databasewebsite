<?php

namespace App\AeoMonitor\Data;

/**
 * One problem a check found on one run. Its fingerprint (check + subject)
 * is what makes it "the same problem" from one run to the next, so the
 * subject must not contain anything that changes between runs.
 */
final class Finding
{
    /**
     * @param string $check    key of the check that found it
     * @param string $subject  stable identity within the check, e.g. "title-missing"
     * @param string $title    one line: what is wrong
     * @param string $details  the evidence (current value, the line, the link)
     * @param string $why      why it matters, for the owner
     * @param string $how      how to fix it, step by step
     * @param string|null $page    the page it is on (path), null for site-wide
     * @param string|null $adminRoute  admin screen where it is fixed (route name)
     * @param string|null $fix     key of a one-click fix (database texts only)
     * @param array<string, string> $fixContext  what the fix needs, e.g. the field
     * @param array<string, string|int> $adminParams  parameters of $adminRoute
     */
    public function __construct(
        public readonly string $check,
        public readonly string $subject,
        public readonly Severity $severity,
        public readonly string $title,
        public readonly string $details,
        public readonly string $why,
        public readonly string $how,
        public readonly ?string $page = null,
        public readonly ?string $adminRoute = null,
        public readonly ?string $fix = null,
        public readonly array $fixContext = [],
        public readonly array $adminParams = [],
    ) {
    }

    /** The same finding, pointed at the admin screen (and fix) for its page. */
    public function withSource(?string $adminRoute, array $adminParams = [], ?string $fix = null, array $fixContext = []): self
    {
        return new self(
            $this->check, $this->subject, $this->severity, $this->title, $this->details, $this->why, $this->how,
            $this->page, $adminRoute ?? $this->adminRoute, $fix ?? $this->fix, $fixContext + $this->fixContext,
            $adminRoute !== null ? $adminParams : $this->adminParams,
        );
    }

    public function fingerprint(): string
    {
        return hash('sha256', $this->check . '|' . ($this->page ?? '*') . '|' . $this->subject);
    }
}
