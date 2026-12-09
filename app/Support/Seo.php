<?php

namespace App\Support;

use App\Models\Content;
use App\Models\SystemSetting;
use Illuminate\Support\Str;

class Seo
{
    /**
     * @param  array{title?: ?string, description?: ?string, keywords?: ?string, image?: ?string, canonical?: ?string, robots?: ?string}  $overrides
     * @return array{title: string, description: string, keywords: string, image: string, canonical: string, robots: string, site_name: string}
     */
    public static function resolve(array $overrides = [], ?string $routeKey = null): array
    {
        $siteName = platform_name();
        $defaults = self::defaults();
        $routeSeo = $routeKey ? self::fromContentSlug($routeKey) : [];

        $title = trim((string) ($overrides['title'] ?? $routeSeo['seo_title'] ?? $defaults['title']));
        $description = trim((string) ($overrides['description'] ?? $routeSeo['seo_description'] ?? $defaults['description']));
        $keywords = trim((string) ($overrides['keywords'] ?? $routeSeo['seo_keywords'] ?? $defaults['keywords']));
        $image = trim((string) ($overrides['image'] ?? $routeSeo['og_image'] ?? $defaults['image']));
        $canonical = trim((string) ($overrides['canonical'] ?? url()->current()));
        $robots = trim((string) ($overrides['robots'] ?? 'index,follow'));

        if ($title === '') {
            $title = $siteName;
        } elseif (! Str::contains(Str::lower($title), Str::lower($siteName))) {
            $title = $title.' · '.$siteName;
        }

        return [
            'title' => $title,
            'description' => Str::limit(strip_tags($description), 160, ''),
            'keywords' => $keywords,
            'image' => $image !== '' ? $image : asset('images/brand/5santim-logo-color-400w.png'),
            'canonical' => $canonical,
            'robots' => $robots,
            'site_name' => $siteName,
        ];
    }

    /**
     * @return array{title: string, description: string, keywords: string, image: string}
     */
    public static function defaults(): array
    {
        return [
            'title' => (string) SystemSetting::get('seo_default_title', platform_name().' · Lowest unique bid auctions'),
            'description' => (string) SystemSetting::get(
                'seo_default_description',
                '5Santim sealed lowest unique bid auctions in Ethiopia. Fund your ETB wallet, pay the entry fee, and win with the lowest unique bid.',
            ),
            'keywords' => (string) SystemSetting::get(
                'seo_default_keywords',
                '5Santim, lowest unique bid, auction Ethiopia, sealed bid, ETB wallet',
            ),
            'image' => (string) SystemSetting::get('seo_default_image', asset('images/brand/5santim-logo-color-400w.png')),
        ];
    }

    /**
     * @return array{seo_title?: ?string, seo_description?: ?string, seo_keywords?: ?string, og_image?: ?string, title?: string}
     */
    public static function fromContent(?Content $content): array
    {
        if (! $content) {
            return [];
        }

        return [
            'title' => $content->localizedSeo('seo_title') ?: $content->localized('title'),
            'description' => $content->localizedSeo('seo_description') ?: Str::limit(strip_tags((string) $content->localized('body')), 160, ''),
            'keywords' => $content->localizedSeo('seo_keywords'),
            'image' => $content->og_image ?: $content->heroImageUrl(),
        ];
    }

    /**
     * @return array{seo_title?: ?string, seo_description?: ?string, seo_keywords?: ?string, og_image?: ?string}
     */
    protected static function fromContentSlug(string $slug): array
    {
        $content = Content::query()
            ->where('slug', $slug)
            ->where('is_published', true)
            ->first();

        if (! $content) {
            return [];
        }

        return [
            'seo_title' => $content->localizedSeo('seo_title') ?: $content->localized('title'),
            'seo_description' => $content->localizedSeo('seo_description'),
            'seo_keywords' => $content->localizedSeo('seo_keywords'),
            'og_image' => $content->og_image,
        ];
    }
}
