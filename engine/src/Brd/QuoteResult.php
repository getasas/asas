<?php

declare(strict_types=1);

namespace Kit\Brd;

/** What a quote check found. Lines are ready to print: "CODE  what is wrong. Fix: what to do". */
final class QuoteResult
{
    /**
     * @param  list<string>  $errors  Q_* lines
     * @param  list<string>  $warnings  W_* lines
     * @param  list<string>  $unverified  "<entry>: <why>" of every entry skipped as unverified
     * @param  bool  $fatal  the check could not run (Q_PLAN, Q_TEXT): there are no counts
     * @param  bool  $stamped  quoteCheck was written into the plan
     */
    public function __construct(
        public readonly bool $ok,
        public readonly array $errors = [],
        public readonly array $warnings = [],
        public readonly array $unverified = [],
        public readonly int $checked = 0,
        public readonly int $found = 0,
        public readonly bool $fatal = false,
        public readonly bool $stamped = false,
        public readonly ?string $text = null,
        public readonly string $extractor = '',
    ) {
    }

    public function toArray(): array
    {
        return [
            'ok' => $this->ok,
            'errors' => $this->errors,
            'warnings' => $this->warnings,
            'unverified' => $this->unverified,
            'checked' => $this->fatal ? null : $this->checked,
            'found' => $this->fatal ? null : $this->found,
            'stamped' => $this->stamped,
            'text' => $this->text,
            'extractor' => $this->extractor,
        ];
    }
}
