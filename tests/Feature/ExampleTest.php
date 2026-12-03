<?php

declare(strict_types=1);

it('renders the calendar home page', function (): void {
    $this->get('/')->assertStatus(200);
});
