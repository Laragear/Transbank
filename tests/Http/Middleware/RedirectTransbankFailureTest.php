<?php

namespace Tests\Http\Middleware;

use Laragear\Transbank\Http\Middleware\RedirectTransbankFailure;
use Tests\TestCase;

class RedirectTransbankFailureTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->match(['get', 'post'], 'confirm', static function (): string {
            return 'ok';
        })->middleware(RedirectTransbankFailure::class);
    }

    public function test_redirects_post_with_transbank_keys_to_the_query(): void
    {
        $this->post('confirm', ['token_ws' => 'foo', 'other' => 'bar'])
            ->assertRedirect('http://localhost/confirm?token_ws=foo');
    }

    public function test_keeps_falsy_values_in_the_query(): void
    {
        $this->post('confirm', ['TBK_ORDEN_COMPRA' => '0', 'TBK_TOKEN' => 'foo'])
            ->assertRedirect('http://localhost/confirm?TBK_TOKEN=foo&TBK_ORDEN_COMPRA=0');
    }

    public function test_passes_get_requests_through(): void
    {
        $this->get('confirm?token_ws=foo')->assertOk();
    }
}
