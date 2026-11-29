<?php

namespace App\Http\Controllers;

use App\Support\Appearance;
use App\Support\Branding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

/**
 * Application Android des livreurs, hors Play Store : page de téléchargement (lien envoyé aux livreurs par
 * WhatsApp) et fichier APK. GitHub compile l'APK et le publie avec version.json dans un dossier public de
 * Cloudflare R2 (platform.courier_apk_url) : production depuis la branche production, préproduction depuis main.
 * L'APK proposé est celui du commit que le serveur fait tourner (commits/<commit>.json) : la production installe
 * la nuit, l'APK d'une version pas encore installée n'est pas proposé avant. À défaut, la dernière publiée.
 */
class CourierAppController extends Controller
{
    private const CACHE_KEY = 'courier-app-release';

    public function show(): View
    {
        $company = rescue(fn () => Branding::company(), null, false);

        return view('apps.courier', [
            'company' => $company?->name ?? config('app.name'),
            'logo' => rescue(fn () => Branding::logoUrl($company), null, false),
            'color' => rescue(fn () => Appearance::for($company)['spaces']['livreur']['color'], Appearance::DEFAULTS['livreur']['color'], false),
            'release' => self::release(),
        ]);
    }

    public function download(): RedirectResponse
    {
        $release = self::release();
        if ($release === null) {
            return redirect()->route('courier-app');
        }

        return redirect()->away(config('platform.courier_apk_url').'/'.$release['apk']);
    }

    /**
     * Dernière version publiée ({version_code, version_name, apk, published_at}), null si rien n'est publié.
     * Gardée 5 minutes (1 minute après un échec, pour ne pas ralentir la page).
     *
     * @return array{version_code: int, version_name: string, apk: string, published_at: ?string}|null
     */
    public static function release(): ?array
    {
        $base = (string) config('platform.courier_apk_url');
        if ($base === '') {
            return null;
        }

        $version = (string) config('platform.app_version');
        $commit = preg_match('/^[0-9a-f]{7,12}$/', $version) ? $version : null;

        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached) && ($cached['source'] ?? null) === $base.'|'.$commit) {
            return $cached['release'];
        }

        $release = ($commit ? self::read($base.'/commits/'.$commit.'.json') : null) ?? self::read($base.'/version.json');

        Cache::put(self::CACHE_KEY, ['source' => $base.'|'.$commit, 'release' => $release], $release ? 300 : 60);

        return $release;
    }

    /** @return array{version_code: int, version_name: string, apk: string, published_at: ?string}|null */
    private static function read(string $url): ?array
    {
        return rescue(function () use ($url) {
            $data = Http::timeout(3)->acceptJson()->get($url)->throw()->json();

            // Nom de fichier simple seulement : la redirection reste dans le dossier publié
            if (! is_array($data) || ! preg_match('/^[\w.-]+\.apk$/', (string) ($data['apk'] ?? '')) || ! is_numeric($data['version_code'] ?? null)) {
                return null;
            }

            return [
                'version_code' => (int) $data['version_code'],
                'version_name' => (string) ($data['version_name'] ?? $data['version_code']),
                'apk' => (string) $data['apk'],
                'published_at' => isset($data['published_at']) ? (string) $data['published_at'] : null,
            ];
        }, null, false);
    }
}
