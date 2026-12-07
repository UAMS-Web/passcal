<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Image;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Downloads original image binaries from the live LiveWhale site (they are not
 * included in the SQL backup) into storage/app/public/images/{lw_gid}/.
 */
class HarvestImages extends Command
{
    protected $signature = 'passcal:harvest-images {--base=https://calendar.uams.edu}';

    protected $description = 'Download original image files from the live LiveWhale site';

    public function handle(): int
    {
        $base = rtrim($this->option('base') ?? throw new \LogicException('The --base option has a default.'), '/');
        $ok = 0;
        $failed = 0;
        $skipped = 0;

        $images = Image::whereNotNull('filename')->whereNull('disk_path')->with('group')->get();
        $this->line("Harvesting {$images->count()} images…");

        foreach ($images as $image) {
            $gid = $image->group?->lw_id;
            if (! $gid || ! $image->extension) {
                $skipped++;

                continue;
            }

            $path = "images/{$gid}/{$image->filename}.{$image->extension}";
            $url = "{$base}/live/image/gid/{$gid}/{$image->filename}.{$image->extension}";

            // Already on disk (e.g. after a --fresh re-import): just relink.
            if (Storage::disk('public')->exists($path)) {
                $image->update(['disk_path' => $path]);
                $ok++;

                continue;
            }

            try {
                $response = Http::timeout(20)->retry(2, 500)->get($url);
                if ($response->successful() && str_starts_with($response->header('Content-Type'), 'image/')) {
                    Storage::disk('public')->put($path, $response->body());
                    $image->update(['disk_path' => $path]);
                    $ok++;
                } else {
                    $failed++;
                    $this->warn("  {$response->status()} {$url}");
                }
            } catch (\Throwable) {
                $failed++;
                $this->warn('  ERR '.$url);
            }
        }

        $this->info("Harvested {$ok}, failed {$failed}, skipped {$skipped} (no gid/extension)");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
