<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Content extends Model
{
    protected $fillable = [
        'group',
        'slug',
        'title',
        'title_am',
        'body_am',
        'cta_label_en',
        'cta_label_am',
        'seo_title',
        'seo_title_am',
        'seo_description',
        'seo_description_am',
        'seo_keywords',
        'seo_keywords_am',
        'og_image',
        'hero_image_path',
        'body',
        'sort_order',
        'is_published',
    ];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }

    public function isHtmlBody(?string $body = null): bool
    {
        return str_contains((string) ($body ?? $this->body), '<');
    }

    public function localized(string $field): ?string
    {
        $amharic = app()->getLocale() === 'am' ? $this->{$field.'_am'} : null;

        return filled($amharic) ? $amharic : ($this->{$field} ?? null);
    }

    public function localizedSeo(string $field): ?string
    {
        $amharic = app()->getLocale() === 'am' ? $this->{$field.'_am'} : null;

        return filled($amharic) ? $amharic : ($this->{$field} ?? null);
    }

    /**
     * @return list<string>
     */
    public static function reservedSlugs(): array
    {
        return [
            'help-center',
            'how-it-works',
            'terms',
            'privacy',
            'contact',
            'home',
            'auctions',
            'winners',
            'login',
            'register',
            'bonus',
        ];
    }

    public function isReserved(): bool
    {
        return in_array($this->slug, self::reservedSlugs(), true);
    }

    public function groupLabel(): string
    {
        return match ($this->group) {
            'page' => 'Website page',
            'seo' => 'Route SEO',
            'faq' => 'FAQ',
            'how' => 'How-it-works step',
            'bonus_faq' => 'Bonus FAQ',
            'bonus_terms' => 'Bonus terms and safeguards',
            default => ucfirst($this->group),
        };
    }

    public function hasSeo(): bool
    {
        return filled($this->seo_title) || filled($this->seo_description) || filled($this->seo_keywords) || filled($this->og_image);
    }

    public function heroImageUrl(): ?string
    {
        return filled($this->hero_image_path)
            ? Storage::disk('public')->url($this->hero_image_path)
            : null;
    }

    public function publicUrl(): ?string
    {
        return match ($this->slug) {
            'help-center' => route('help'),
            'how-it-works' => route('how'),
            'terms' => route('terms'),
            'privacy' => route('privacy'),
            'contact' => route('contact'),
            'home' => route('home'),
            'auctions' => route('auctions.index'),
            'winners' => route('winners'),
            'bonus' => route('bonuses.index'),
            'login' => route('login'),
            'register' => route('register'),
            default => $this->group === 'page' ? route('pages.show', $this->slug) : null,
        };
    }
}
