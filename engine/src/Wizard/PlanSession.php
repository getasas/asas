<?php

declare(strict_types=1);

namespace Kit\Wizard;

/**
 * The plan the wizard is editing and what it knows about it: the plan object (fields the wizard does not edit are kept
 * as they are), the file it was opened from or saved to, whether it has unsaved changes, the last destination folder,
 * and the engine's last check and preview answers. The edits follow the kit ui page ("Page state" in web/README.md);
 * none of them holds a module, option or conflict rule.
 */
final class PlanSession
{
    /** The last `plan:check --json` answer, or null before the first check (or when the engine could not answer). */
    public ?array $check = null;

    /** The last `new --dry-run --json` answer; null when the check did not pass. */
    public ?array $preview = null;

    /** The last folder a project was created in. */
    public ?string $destination = null;

    public function __construct(
        public \stdClass $plan,
        public ?string $path = null,
        public bool $dirty = false,
    ) {
        // An empty "options" list from a hand-written file is the empty object the format wants (as the page does).
        if (is_array($plan->options ?? null) && $plan->options === []) {
            $plan->options = new \stdClass();
        }
    }

    /** The plan for a new project, as the page makes it. */
    public static function fresh(string $project, string $client, string $preset): self
    {
        return new self((object) [
            'kitPlan' => 1,
            'project' => $project,
            'client' => $client,
            'source' => 'manual',
            'preset' => $preset,
            'modules' => [],
            'without' => [],
            'options' => new \stdClass(),
            'assumptions' => [],
            'unmet' => [],
        ], null, true);
    }

    public function project(): string
    {
        return self::text($this->plan->project ?? '');
    }

    public function client(): string
    {
        return self::text($this->plan->client ?? '');
    }

    public function preset(): string
    {
        return self::text($this->plan->preset ?? '');
    }

    /** The workspace of the plan: what the project gets beside the backend. No field means full. */
    public function workspace(): string
    {
        $w = self::text($this->plan->workspace ?? '');

        return $w !== '' ? $w : 'full';
    }

    /** Sets the workspace; full (the default) removes the field, as the plan file leaves it out. */
    public function setWorkspace(string $workspace): void
    {
        if ($workspace === 'full') {
            unset($this->plan->workspace);
        } else {
            $this->plan->workspace = $workspace;
        }
        $this->dirty = true;
    }

    /** The last check passed. */
    public function checkOk(): bool
    {
        return ($this->check['ok'] ?? false) === true;
    }

    /** The last preview answered without a refusal. */
    public function previewOk(): bool
    {
        return ($this->preview['ok'] ?? false) === true;
    }

    /** The entry named $name in "modules" or "without", or null. */
    public function entry(string $field, string $name): ?\stdClass
    {
        foreach ($this->list($field) as $e) {
            if ($e instanceof \stdClass && ($e->name ?? null) === $name) {
                return $e;
            }
        }

        return null;
    }

    /** Adds { name, reason } to "modules" or "without" (nothing when it is there already). */
    public function addEntry(string $field, string $name, string $reason): void
    {
        if ($this->entry($field, $name) !== null) {
            return;
        }
        if (! is_array($this->plan->{$field} ?? null)) {
            $this->plan->{$field} = [];
        }
        $this->plan->{$field}[] = (object) ['name' => $name, 'reason' => $reason];
        $this->dirty = true;
    }

    /** Removes the entry named $name from "modules" or "without". */
    public function removeEntry(string $field, string $name): void
    {
        if (! is_array($this->plan->{$field} ?? null) || $this->entry($field, $name) === null) {
            return;
        }
        $this->plan->{$field} = array_values(array_filter(
            $this->plan->{$field},
            fn ($e) => ! ($e instanceof \stdClass && ($e->name ?? null) === $name),
        ));
        $this->dirty = true;
    }

    /** The entries of "modules" or "without" (objects only). @return list<\stdClass> */
    public function list(string $field): array
    {
        $list = $this->plan->{$field} ?? null;

        return is_array($list) ? array_values(array_filter($list, fn ($e) => $e instanceof \stdClass)) : [];
    }

    /** The plan's options as id => entry. @return array<string,mixed> */
    public function options(): array
    {
        $options = $this->plan->options ?? null;

        return $options instanceof \stdClass ? get_object_vars($options) : [];
    }

    /** The value the plan sets for option $id, or null when the plan does not set it. */
    public function optionValue(string $id): ?string
    {
        $entry = $this->options()[$id] ?? null;

        return $entry instanceof \stdClass && isset($entry->value) ? self::text($entry->value) : null;
    }

    /** Sets option $id to { value, reason }. */
    public function setOption(string $id, string $value, string $reason): void
    {
        if (! ($this->plan->options ?? null) instanceof \stdClass) {
            $this->plan->options = new \stdClass();
        }
        $this->plan->options->{$id} = (object) ['value' => $value, 'reason' => $reason];
        $this->dirty = true;
    }

    /** Removes option $id from the plan (the option then keeps its default). */
    public function removeOption(string $id): void
    {
        $options = $this->plan->options ?? null;
        if ($options instanceof \stdClass && property_exists($options, $id)) {
            unset($options->{$id});
            $this->dirty = true;
        }
    }

    /** @return list<string> the keys in "acknowledged" */
    public function acknowledged(): array
    {
        $list = $this->plan->acknowledged ?? null;

        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }

    /** Adds or removes $key in "acknowledged"; an empty list removes the field (as the page does). */
    public function setAck(string $key, bool $on): void
    {
        $keys = array_values(array_filter($this->acknowledged(), fn ($k) => $k !== $key));
        if ($on) {
            $keys[] = $key;
        }
        if ($keys !== []) {
            $this->plan->acknowledged = $keys;
        } else {
            unset($this->plan->acknowledged);
        }
        $this->dirty = true;
    }

    /** Sets the country code. */
    public function setCountry(string $country): void
    {
        $this->plan->country = $country;
        $this->dirty = true;
    }

    /** A JSON value as text (null and arrays as empty text). */
    public static function text(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return is_scalar($value) ? (string) $value : '';
    }
}
