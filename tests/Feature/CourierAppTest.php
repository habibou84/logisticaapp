<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Page de téléchargement de l'application Android des livreurs (/application-livreur) : APK publié par GitHub
 * dans un dossier public de Cloudflare R2, décrit par version.json.
 */
class CourierAppTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    private const BASE = 'https://pub-test.r2.dev/livreur/production';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildWorld();
        Cache::flush();
        config(['platform.courier_apk_url' => self::BASE, 'platform.app_version' => '']);
    }

    public function test_the_page_offers_the_latest_published_version(): void
    {
        Http::fake([self::BASE.'/version.json' => Http::response([
            'version_code' => 84, 'version_name' => '1.84', 'apk' => 'jibiat-livreur-1.84.apk', 'published_at' => '2026-11-29T12:00:00Z',
        ])]);

        $this->get('/application-livreur')->assertOk()
            ->assertSee('Télécharger l\'application', false)->assertSee('version 1.84')->assertSee('29 novembre 2026')
            ->assertSee('/application-livreur/telecharger', false);
        $this->get('/application-livreur/telecharger')->assertRedirect(self::BASE.'/jibiat-livreur-1.84.apk');

        // version.json lu une fois, puis gardé
        $this->get('/application-livreur')->assertOk();
        Http::assertSentCount(1);
    }

    public function test_the_apk_of_the_installed_commit_is_offered(): void
    {
        // Production pas encore installée : la dernière publiée est plus récente que le code du serveur
        config(['platform.app_version' => 'abc1234']);
        Http::fake([
            self::BASE.'/commits/abc1234.json' => Http::response(['version_code' => 80, 'version_name' => '1.80', 'apk' => 'jibiat-livreur-1.80.apk']),
            self::BASE.'/version.json' => Http::response(['version_code' => 84, 'version_name' => '1.84', 'apk' => 'jibiat-livreur-1.84.apk']),
        ]);
        $this->get('/application-livreur/telecharger')->assertRedirect(self::BASE.'/jibiat-livreur-1.80.apk');

        // Commit sans APK publié : la dernière publiée
        Cache::flush();
        config(['platform.app_version' => 'def5678']);
        Http::fake([
            self::BASE.'/commits/*' => Http::response('', 404),
            self::BASE.'/version.json' => Http::response(['version_code' => 84, 'version_name' => '1.84', 'apk' => 'jibiat-livreur-1.84.apk']),
        ]);
        $this->get('/application-livreur/telecharger')->assertRedirect(self::BASE.'/jibiat-livreur-1.84.apk');
    }

    public function test_nothing_published_yet(): void
    {
        config(['platform.courier_apk_url' => '']);
        Http::fake();

        $this->get('/application-livreur')->assertOk()->assertSee('Bientôt disponible')->assertDontSee('Télécharger l\'application', false);
        $this->get('/application-livreur/telecharger')->assertRedirect(route('courier-app'));
        Http::assertNothingSent();
    }

    public function test_an_unreachable_or_odd_version_file_is_ignored(): void
    {
        Http::fake([self::BASE.'/version.json' => Http::response('', 404)]);
        $this->get('/application-livreur')->assertOk()->assertSee('Bientôt disponible');

        // Jamais de redirection hors du dossier publié
        Cache::flush();
        Http::fake([self::BASE.'/version.json' => Http::response(['version_code' => 2, 'apk' => '../../ailleurs.apk'])]);
        $this->get('/application-livreur/telecharger')->assertRedirect(route('courier-app'));
    }
}
