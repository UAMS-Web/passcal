<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_calendar_home_page_renders(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }
}
