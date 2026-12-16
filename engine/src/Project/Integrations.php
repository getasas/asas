<?php

declare(strict_types=1);

namespace Kit\Project;

/**
 * A module's `integrations` list (module.json) holds two kinds of line in one list, and nothing in the data marks which
 * is which (found by a stranger trial, 2026-12-16, on Review: "What the client must provide" had 35 lines, most of them
 * notes for developers):
 *
 *  - something a client really gives: a key, an account, a legal name ("Firebase project (FCM)", "Google Cloud: one OAuth
 *    client id per platform", "The platform's legal name, VAT number ...");
 *  - how the module works with another one ("bookings: the request, acceptance ... messages", "another model: implement
 *    Modules\Reports\Contracts\ReportTarget").
 *
 * The only thing that tells them apart is the shape of the line, so the rule lives here, in one place, with its tests.
 * A line is a note for developers when:
 *  - its first part, before the first ":", names only modules (lowercase kebab names, with "(link)" or "(or ...)"
 *    beside them, joined by "and", "or" or commas): "providers (link): active, pending ...";
 *  - or it starts "another", "any module" or "a module" ("another record (an order, a ticket): implement ...");
 *  - or it talks code: a Modules\ namespace, a contract, the README, a runbook, a later module.
 * Everything else is for the client. A module that needs a line the rule gets wrong is fixed by rewording the line.
 */
final class Integrations
{
    private const NAME = '[a-z][a-z0-9]*(?:-[a-z0-9]+)*(?: \((?:link|or )[^)]*\))?';

    public static function isNote(string $text): bool
    {
        $text = trim($text);
        if (preg_match('/Modules\\\\|\bcontracts?\b|README|runbook|\ba later module\b|\bregister\(/i', $text) === 1) {
            return true;
        }
        $colon = strpos($text, ':');
        if ($colon === false) {
            return false;
        }
        $left = trim(substr($text, 0, $colon));
        if (preg_match('/^(another|any module|a module)\b/', $left) === 1) {
            return true;
        }

        return preg_match('/^'.self::NAME.'(?:(?:, | and | or | and\/or )'.self::NAME.')*$/', $left) === 1;
    }
}
