<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    public function test_common_error_pages_are_friendly_and_show_the_status_code(): void
    {
        $cases = [
            400 => 'Permintaan tidak dapat diproses',
            401 => 'Akses perlu diverifikasi',
            403 => 'Halaman ini tidak tersedia untukmu',
            404 => 'Sepertinya kamu tersesat',
            405 => 'Halaman tidak dapat dibuka dengan cara itu',
            419 => 'Sesi kamu sudah kedaluwarsa',
            422 => 'Data yang dikirim belum sesuai',
            429 => 'Terlalu banyak percobaan',
            500 => 'Maaf, ada kendala di server',
            503 => 'Kami sedang melakukan pembaruan',
        ];

        foreach ($cases as $status => $heading) {
            Route::get('/_error-audit/'.$status, fn () => abort($status));
            $this->get('/_error-audit/'.$status)
                ->assertStatus($status)
                ->assertSee((string) $status)
                ->assertSee($heading)
                ->assertSee('Kembali ke beranda');
        }
    }

    public function test_fallback_4xx_and_5xx_pages_render_for_other_status_codes(): void
    {
        Route::get('/_error-audit/418', fn () => abort(418));
        $this->get('/_error-audit/418')
            ->assertStatus(418)
            ->assertSee('418')
            ->assertSee('Permintaan tidak dapat diproses');

        Route::get('/_error-audit/501', fn () => abort(501));
        $this->get('/_error-audit/501')
            ->assertStatus(501)
            ->assertSee('501')
            ->assertSee('Maaf, ada kendala di server');
    }

    public function test_server_error_page_does_not_expose_exception_details(): void
    {
        config(['app.debug' => false]);
        Route::get('/_error-audit/exception', fn () => throw new \RuntimeException('detail-rahasia-server'));

        $this->get('/_error-audit/exception')
            ->assertStatus(500)
            ->assertSee('Maaf, ada kendala di server')
            ->assertDontSee('detail-rahasia-server');
    }
}
