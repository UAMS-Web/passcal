<?php

declare(strict_types=1);

// cspell:ignore passcal

namespace App\Console\Commands;

use App\Services\Sync\HtmlSanitizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-time cleanup of event rows stored before the import sanitized its HTML
 * fields. Every event is read, because a shared copy of an imported event
 * carries the same content without a LiveWhale id. Writes go through the query
 * builder, so `updated_at` does not move.
 *
 * What is removed is not kept anywhere, so back up the events table first, and
 * run the migrations first: a cleaned value can be longer than it was. Badly
 * nested markup can be rewritten once more by a second run.
 */
class CleanImportedHtml extends Command
{
    protected $signature = 'passcal:clean-imported-html {--dry-run : Report what would change without writing}';

    protected $description = 'Sanitize the HTML and link fields of stored events';

    public function handle(HtmlSanitizer $sanitizer): int
    {
        $dry = $this->option('dry-run');
        $total = 0;

        $columns = [
            'summary' => $sanitizer->sanitizeMarkup(...),
            'description' => $sanitizer->sanitizeMarkup(...),
            'contact_info' => $sanitizer->sanitizeMarkup(...),
            'online_instructions' => $sanitizer->sanitizeMarkup(...),
            'online_url' => $sanitizer->sanitizeLink(...),
        ];

        DB::table('events')
            ->select(['id', ...array_keys($columns)])
            ->orderBy('id')
            ->each(function (object $row) use ($columns, $dry, &$total): void {
                /** @var object{id: int, summary: ?string, description: ?string, contact_info: ?string, online_instructions: ?string, online_url: ?string} $row */
                $changes = [];
                foreach ($columns as $column => $clean) {
                    /** @var string|null $current */
                    $current = $row->{$column};
                    $cleaned = $clean($current);
                    if ($cleaned !== $current) {
                        $changes[$column] = $cleaned;
                    }
                }

                if ($changes === []) {
                    return;
                }

                $total++;
                $this->line("  event {$row->id}: ".implode(', ', array_keys($changes)));
                if (! $dry) {
                    DB::table('events')->where('id', $row->id)->update($changes);
                }
            });

        $this->info($dry ? "Dry run: {$total} event(s) would be cleaned." : "{$total} event(s) cleaned.");

        return self::SUCCESS;
    }
}
