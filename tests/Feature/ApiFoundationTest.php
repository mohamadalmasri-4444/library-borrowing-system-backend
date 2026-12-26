<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Checks the API foundation: JSON envelope, error handling and language selection.
 * Uses a route that requires authentication, so it never touches the database.
 */
class ApiFoundationTest extends TestCase
{
    private const PROTECTED_ROUTE = '/api/borrowing-requests';

    public function test_unknown_api_route_returns_json_404(): void
    {
        $this->getJson('/api/does-not-exist')
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_protected_route_returns_401_in_english_when_requested(): void
    {
        $this->getJson(self::PROTECTED_ROUTE, ['Accept-Language' => 'en'])
            ->assertUnauthorized()
            ->assertExactJson([
                'success' => false,
                'message' => 'You must be logged in to continue.',
            ])
            ->assertHeader('Content-Language', 'en');
    }

    public function test_protected_route_returns_401_in_arabic_when_requested(): void
    {
        $this->getJson(self::PROTECTED_ROUTE, ['Accept-Language' => 'ar'])
            ->assertUnauthorized()
            ->assertExactJson([
                'success' => false,
                'message' => trans('messages.unauthenticated', [], 'ar'),
            ])
            ->assertHeader('Content-Language', 'ar');
    }

    public function test_accept_language_with_region_and_quality_is_understood(): void
    {
        $this->getJson(self::PROTECTED_ROUTE, ['Accept-Language' => 'en-US,en;q=0.9,ar;q=0.8'])
            ->assertHeader('Content-Language', 'en');
    }

    public function test_unsupported_language_falls_back_to_arabic(): void
    {
        $this->getJson(self::PROTECTED_ROUTE, ['Accept-Language' => 'fr'])
            ->assertHeader('Content-Language', 'ar');
    }

    public function test_api_answers_with_json_even_without_json_accept_header(): void
    {
        $this->get(self::PROTECTED_ROUTE)
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }
}
