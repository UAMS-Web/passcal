<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-time cleanup: LiveWhale stores plain-text labels HTML-encoded
 * ("Outreach &amp; Engagement"), and the import kept them verbatim, so the
 * literal entity shows wherever the field is rendered as escaped text.
 *
 * This decodes the title / name / location fields only. Rich-text fields that
 * are legitimately HTML (events.description) are left untouched. Idempotent:
 * a value with no entity decodes to itself, so re-running is a no-op, and the
 * importer now decodes the same fields at the source.
 */
class DecodeEntities extends Command
{
    protected $signature = 'passcal:decode-entities {--dry-run : Report what would change without writing}';

    protected $description = 'Decode HTML entities left in plain-text title/name/location fields by the LiveWhale import';

    /** @var array<string, string[]> table => plain-text columns */
    private const array TARGETS = [
        'groups' => ['name', 'public_name'],
        'event_types' => ['title'],
        'tags' => ['title'],
        'places' => ['title'],
        'widgets' => ['title', 'name'],
        'linked_calendars' => ['title'],
        'events' => ['title', 'location_text'],
    ];

    public function handle(): int
    {
        // A flag option is already a boolean.
        // @pest-mutate-ignore: RemoveBooleanCast
        $dry = (bool) $this->option('dry-run');
        $total = 0;

        foreach (self::TARGETS as $table => $columns) {
            $fixed = 0;
            foreach ($columns as $column) {
                // Entities always contain '&', so only those rows can change.
                $rows = DB::table($table)
                    ->select('id', $column)
                    ->whereNotNull($column)
                    ->where($column, 'like', '%&%')
                    ->get();

                foreach ($rows as $row) {
                    $value = $row->{$column};
                    // Every target column is text, so the value is already a string.
                    // @pest-mutate-ignore: RemoveStringCast
                    $decoded = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if ($decoded === $value) {
                        continue;
                    }

                    $fixed++;
                    if (! $dry) {
                        DB::table($table)->where('id', $row->id)->update([$column => $decoded]);
                    }
                }
            }

            if ($fixed > 0) {
                $this->line(sprintf('  %-18s %d %s', $table, $fixed, $dry ? 'would change' : 'updated'));
            }

            $total += $fixed;
        }

        $this->info(($dry ? 'Dry run — ' : '')."{$total} field(s) ".($dry ? 'would be decoded.' : 'decoded.'));

        return self::SUCCESS;
    }
}
