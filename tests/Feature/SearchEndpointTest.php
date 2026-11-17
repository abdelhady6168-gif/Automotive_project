<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /search — the JSON data behind the search overlay.
 */
class SearchEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_empty_search_returns_the_first_six_vehicles(): void
    {
        $response = $this->getJson(route('search'));

        $response->assertOk()
            ->assertJsonCount(6, 'results')
            ->assertJsonStructure(['results' => [['manufacturer', 'model', 'url']]])
            ->assertJsonPath('results.0.manufacturer', 'Aston Martin')
            ->assertJsonPath('results.0.model', 'DB12');
    }

    public function test_search_returns_the_matching_vehicle_with_its_page_url(): void
    {
        $this->getJson(route('search', ['q' => 'jesko']))
            ->assertOk()
            ->assertExactJson(['results' => [[
                'manufacturer' => 'Koenigsegg',
                'model' => 'Jesko',
                'url' => route('vehicles.show', 'koenigsegg-jesko'),
            ]]]);
    }

    public function test_search_is_case_insensitive_and_capped_at_eight(): void
    {
        $this->getJson(route('search', ['q' => 'PORSCHE']))->assertJsonCount(3, 'results');
        $this->getJson(route('search', ['q' => 'a']))->assertJsonCount(8, 'results');
    }

    public function test_overlong_search_is_rejected_with_a_validation_error(): void
    {
        $this->getJson(route('search', ['q' => str_repeat('x', 101)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');
    }

    public function test_non_text_search_is_rejected(): void
    {
        $this->getJson(route('search').'?q[]=porsche')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');
    }

    public function test_html_in_the_search_is_treated_as_text(): void
    {
        $this->getJson(route('search', ['q' => '<script>alert(1)</script>']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['results' => []]);
    }

    public function test_search_is_rate_limited(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->getJson(route('search'))->assertOk();
        }

        $this->getJson(route('search'))->assertTooManyRequests();
    }
}
