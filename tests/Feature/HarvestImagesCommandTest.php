<?php

declare(strict_types=1);

use App\Models\Group;
use App\Models\Image;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

/**
 * The passcal:harvest-images command: App\Console\Commands\HarvestImages.
 */
beforeEach(function (): void {
    Storage::fake('public');
    Http::preventStrayRequests();
    Sleep::fake();
});

/** @param  array<string, mixed>  $attributes */
function harvestImage(array $attributes = []): Image
{
    $group = Group::firstOrCreate(['slug' => 'h'], ['name' => 'H', 'timezone' => 'America/Chicago', 'lw_id' => 7]);

    return Image::create(array_merge(['group_id' => $group->id, 'filename' => 'photo', 'extension' => 'jpg'], $attributes));
}

it('downloads an image from the default site', function (): void {
    $image = harvestImage();
    $asked = [];
    Http::fake(function (Request $request, array $options) use (&$asked) {
        $asked[] = [$request->url(), $options['timeout']];

        return Http::response('bytes', 200, ['Content-Type' => 'image/jpeg']);
    });

    expect(runCommand('passcal:harvest-images'))->toBe([0, [
        "Harvesting 1 images\u{2026}",
        'Harvested 1, failed 0, skipped 0 (no gid/extension)',
    ]]);

    expect($asked)->toBe([['https://calendar.uams.edu/live/image/gid/7/photo.jpg', 20]])
        ->and(Storage::disk('public')->get('images/7/photo.jpg'))->toBe('bytes')
        ->and(stored($image)->disk_path)->toBe('images/7/photo.jpg');
});

it('takes another base address, with or without a trailing slash', function (): void {
    harvestImage();
    Http::fake(['*' => Http::response('bytes', 200, ['Content-Type' => 'image/png'])]);

    runCommand('passcal:harvest-images', ['--base' => 'https://mirror.test/']);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://mirror.test/live/image/gid/7/photo.jpg');
});

it('relinks files already on disk without a request', function (): void {
    $image = harvestImage();
    $second = harvestImage(['filename' => 'other']);
    Storage::disk('public')->put('images/7/photo.jpg', 'old');
    Storage::disk('public')->put('images/7/other.jpg', 'old');
    Http::fake();

    expect(runCommand('passcal:harvest-images')[1][1])->toBe('Harvested 2, failed 0, skipped 0 (no gid/extension)')
        ->and(stored($image)->disk_path)->toBe('images/7/photo.jpg')
        ->and(stored($second)->disk_path)->toBe('images/7/other.jpg');
    Http::assertNothingSent();
});

it('skips an image with no group id or extension, and leaves out linked or unnamed ones', function (): void {
    harvestImage(['group_id' => null]);
    harvestImage(['group_id' => Group::create(['slug' => 'n', 'name' => 'N', 'timezone' => 'UTC'])->id]);
    harvestImage(['extension' => null]);
    harvestImage(['filename' => null]);
    harvestImage(['disk_path' => 'images/7/photo.jpg']);
    Storage::disk('public')->put('images/7/last.jpg', 'old');
    harvestImage(['filename' => 'last']);
    Http::fake();

    expect(runCommand('passcal:harvest-images'))->toBe([0, [
        "Harvesting 4 images\u{2026}",
        'Harvested 1, failed 0, skipped 3 (no gid/extension)',
    ]]);
});

it('warns about a response that is not an image and fails', function (int $status, string $type): void {
    harvestImage();
    harvestImage(['filename' => 'second']);
    Http::fake(['*' => Http::response('x', $status, ['Content-Type' => $type])]);

    expect(runCommand('passcal:harvest-images'))->toBe([1, [
        "Harvesting 2 images\u{2026}",
        "  {$status} https://calendar.uams.edu/live/image/gid/7/photo.jpg",
        "  {$status} https://calendar.uams.edu/live/image/gid/7/second.jpg",
        'Harvested 0, failed 2, skipped 0 (no gid/extension)',
    ]]);

    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'a page' => [200, 'text/html'],
    'an unsuccessful status with an image type' => [304, 'image/jpeg'],
]);

it('tries twice, half a second apart, before counting an error', function (): void {
    harvestImage();
    harvestImage(['filename' => 'second']);
    Http::fake(['*' => Http::response('', 500)]);

    expect(runCommand('passcal:harvest-images'))->toBe([1, [
        "Harvesting 2 images\u{2026}",
        '  ERR https://calendar.uams.edu/live/image/gid/7/photo.jpg',
        '  ERR https://calendar.uams.edu/live/image/gid/7/second.jpg',
        'Harvested 0, failed 2, skipped 0 (no gid/extension)',
    ]]);

    Http::assertSentCount(4);
    Sleep::assertSequence([Sleep::for(500)->milliseconds(), Sleep::for(500)->milliseconds()]);
});
