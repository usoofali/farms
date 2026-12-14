<?php

use App\Models\Farm;
use Database\Seeders\EggGradeSeeder;
use Database\Seeders\FarmSeeder;

test('returns a successful response for the public home page', function (): void {
    $response = $this->get(route('home'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Welcome')
            ->has('farms', 0)
            ->has('eggGrades', 0));
});

test('public home page shares active farm locations and saleable egg grades', function (): void {
    $this->seed([FarmSeeder::class, EggGradeSeeder::class]);

    $response = $this->get(route('home'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Welcome')
            ->has('farms', Farm::query()->count())
            ->has('eggGrades', 5));
});
