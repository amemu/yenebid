<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApplicationErrorLog;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Content;
use App\Models\PaymentMethod;
use App\Models\SupportTicket;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Wallet;
use App\Services\AdminReportService;
use App\Services\AuditLogger;
use App\Services\ImageOptimizer;
use App\Services\SmsEthiopiaGateway;
use App\Support\AdminListFilters;
use App\Support\StarPaySettings;
use App\Support\TelegramAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class SystemController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AdminReportService $reports,
        private readonly ImageOptimizer $images,
    ) {}

    public function categories()
    {
        return view('admin.system.categories', [
            'categories' => Category::query()->withCount('auctions')->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function storeCategory(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        Category::query()->create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'description' => $data['description'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', 'Category created.');
    }

    public function updateCategory(Request $request, Category $category)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $category->fill([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'description' => $data['description'] ?? null,
            'sort_order' => $data['sort_order'] ?? $category->sort_order,
            'is_active' => $request->boolean('is_active'),
        ])->save();

        return back()->with('success', 'Category updated.');
    }

    public function destroyCategory(Category $category)
    {
        if ($category->auctions()->exists()) {
            return back()->with('error', 'Cannot delete “'.$category->name.'” while auctions still use it. Deactivate it instead.');
        }

        $category->delete();

        return back()->with('success', 'Category deleted.');
    }

    public function bulkCategories(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:categories,id'],
            'action' => ['required', Rule::in(['activate', 'deactivate', 'delete'])],
        ]);

        $categories = Category::query()->whereIn('id', $data['ids'])->get();
        $changed = 0;

        foreach ($categories as $category) {
            if ($data['action'] === 'delete') {
                if ($category->auctions()->exists()) {
                    continue;
                }
                $category->delete();
                $changed++;

                continue;
            }

            $category->is_active = $data['action'] === 'activate';
            $category->save();
            $changed++;
        }

        return back()->with('success', "Updated {$changed} categor".($changed === 1 ? 'y' : 'ies').'.');
    }

    public function content(Request $request)
    {
        $group = $request->string('group')->toString() ?: 'page';
        $q = trim($request->string('q')->toString());

        $contents = Content::query()
            ->when($group !== 'all', fn ($query) => $query->where('group', $group))
            ->when($q !== '', function ($query) use ($q): void {
                $like = '%'.$q.'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('title', 'like', $like)
                        ->orWhere('title_am', 'like', $like)
                        ->orWhere('slug', 'like', $like)
                        ->orWhere('seo_title', 'like', $like)
                        ->orWhere('seo_title_am', 'like', $like);
                });
            })
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get();

        $counts = Content::query()
            ->selectRaw('`group`, count(*) as aggregate')
            ->groupBy('group')
            ->pluck('aggregate', 'group');

        return view('admin.system.content-index', [
            'contents' => $contents,
            'group' => $group,
            'q' => $q,
            'counts' => $counts,
            'total' => Content::query()->count(),
        ]);
    }

    public function createContent(Request $request)
    {
        return view('admin.system.content-form', [
            'content' => new Content([
                'group' => $request->string('group')->toString() ?: 'page',
                'is_published' => true,
                'sort_order' => 0,
                'body' => '',
            ]),
            'editing' => false,
        ]);
    }

    public function storeContent(Request $request)
    {
        $data = $this->validatedContent($request);
        $heroImagePath = isset($data['hero_image'])
            ? $this->images->store($data['hero_image'], 'content/hero-images')
            : null;

        try {
            $content = Content::query()->create([
                'group' => $data['group'],
                'slug' => Str::slug($data['slug']),
                'title' => $data['title'],
                'body' => $data['body'],
                'title_am' => $data['title_am'] ?? null,
                'body_am' => $data['body_am'] ?? null,
                'cta_label_en' => $data['cta_label_en'] ?? null,
                'cta_label_am' => $data['cta_label_am'] ?? null,
                'seo_title' => $data['seo_title'] ?? null,
                'seo_title_am' => $data['seo_title_am'] ?? null,
                'seo_description' => $data['seo_description'] ?? null,
                'seo_description_am' => $data['seo_description_am'] ?? null,
                'seo_keywords' => $data['seo_keywords'] ?? null,
                'seo_keywords_am' => $data['seo_keywords_am'] ?? null,
                'og_image' => $data['og_image'] ?? null,
                'hero_image_path' => $heroImagePath,
                'sort_order' => $data['sort_order'] ?? 0,
                'is_published' => $request->boolean('is_published', true),
            ]);
        } catch (Throwable $exception) {
            if ($heroImagePath) {
                Storage::disk('public')->delete($heroImagePath);
            }

            throw $exception;
        }
        $this->audit->log('content.created', $content, [], ['title' => $content->title], $request->user());

        return redirect()
            ->route('admin.content.edit', $content)
            ->with('success', 'Page created. You can keep editing content and SEO.');
    }

    public function editContent(Content $content)
    {
        return view('admin.system.content-form', [
            'content' => $content,
            'editing' => true,
        ]);
    }

    public function updateContent(Request $request, Content $content)
    {
        $data = $this->validatedContent($request, $content);
        $oldHeroImagePath = $content->hero_image_path;
        $newHeroImagePath = isset($data['hero_image'])
            ? $this->images->store($data['hero_image'], 'content/hero-images')
            : null;
        $heroImagePath = $newHeroImagePath
            ?? ($request->boolean('remove_hero_image') ? null : $oldHeroImagePath);

        $slug = $content->isReserved()
            ? $content->slug
            : Str::slug($data['slug']);

        try {
            $content->fill([
                'group' => $content->isReserved() ? $content->group : $data['group'],
                'slug' => $slug,
                'title' => $data['title'],
                'body' => $data['body'],
                'title_am' => $data['title_am'] ?? null,
                'body_am' => $data['body_am'] ?? null,
                'cta_label_en' => $data['cta_label_en'] ?? null,
                'cta_label_am' => $data['cta_label_am'] ?? null,
                'seo_title' => $data['seo_title'] ?? null,
                'seo_title_am' => $data['seo_title_am'] ?? null,
                'seo_description' => $data['seo_description'] ?? null,
                'seo_description_am' => $data['seo_description_am'] ?? null,
                'seo_keywords' => $data['seo_keywords'] ?? null,
                'seo_keywords_am' => $data['seo_keywords_am'] ?? null,
                'og_image' => $data['og_image'] ?? null,
                'hero_image_path' => $heroImagePath,
                'sort_order' => $data['sort_order'] ?? $content->sort_order,
                'is_published' => $request->boolean('is_published'),
            ])->save();
        } catch (Throwable $exception) {
            if ($newHeroImagePath) {
                Storage::disk('public')->delete($newHeroImagePath);
            }

            throw $exception;
        }

        if ($oldHeroImagePath && $oldHeroImagePath !== $heroImagePath) {
            Storage::disk('public')->delete($oldHeroImagePath);
        }
        $this->audit->log('content.updated', $content, [], ['title' => $content->title], $request->user());

        return redirect()
            ->route('admin.content.edit', $content)
            ->with('success', 'Page content and SEO saved.');
    }

    public function toggleContentPublish(Content $content)
    {
        $content->is_published = ! $content->is_published;
        $content->save();
        $this->audit->log(
            $content->is_published ? 'content.published' : 'content.unpublished',
            $content,
            [],
            ['title' => $content->title],
            request()->user(),
        );

        return back()->with('success', $content->is_published ? 'Page enabled.' : 'Page disabled.');
    }

    public function destroyContent(Request $request, Content $content)
    {
        if ($content->isReserved()) {
            return back()->withErrors(['content' => 'Core pages cannot be deleted. Disable them instead, or edit their content/SEO.']);
        }

        $title = $content->title;
        $heroImagePath = $content->hero_image_path;
        $content->delete();
        if ($heroImagePath) {
            Storage::disk('public')->delete($heroImagePath);
        }
        $this->audit->log('content.deleted', null, ['title' => $title], [], $request->user());

        return redirect()
            ->route('admin.content.index', ['group' => 'page'])
            ->with('success', 'Page deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedContent(Request $request, ?Content $content = null): array
    {
        return $request->validate([
            'group' => ['required', 'in:page,seo,faq,how,bonus_faq,bonus_terms'],
            'slug' => [
                'required',
                'string',
                'max:80',
                Rule::unique('contents', 'slug')->ignore($content?->id),
            ],
            'title' => ['required', 'string', 'max:180'],
            'title_am' => ['nullable', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:200000'],
            'body_am' => ['nullable', 'string', 'max:200000'],
            'cta_label_en' => ['nullable', 'string', 'max:120'],
            'cta_label_am' => ['nullable', 'string', 'max:120'],
            'seo_title' => ['nullable', 'string', 'max:180'],
            'seo_title_am' => ['nullable', 'string', 'max:180'],
            'seo_description' => ['nullable', 'string', 'max:500'],
            'seo_description_am' => ['nullable', 'string', 'max:500'],
            'seo_keywords' => ['nullable', 'string', 'max:500'],
            'seo_keywords_am' => ['nullable', 'string', 'max:500'],
            'og_image' => ['nullable', 'string', 'max:500'],
            'hero_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'remove_hero_image' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_published' => ['nullable', 'boolean'],
        ]);
    }

    public function settings()
    {
        return view('admin.system.settings', [
            'settings' => SystemSetting::query()
                ->whereNotIn('group', ['telegram', 'sms'])
                ->orderBy('group')
                ->orderBy('label')
                ->get(),
            'methods' => PaymentMethod::query()->orderBy('name')->get(),
            'chapaConfigured' => filled(config('santim.chapa.secret')),
            'starpayConfigured' => StarPaySettings::isConfigured(),
            'starpayWebhookConfigured' => StarPaySettings::webhookConfigured(),
            'mailer' => config('mail.default'),
            'timezone' => config('app.timezone'),
        ]);
    }

    public function telegram()
    {
        $this->ensureTelegramSettings();
        $sms = app(SmsEthiopiaGateway::class);

        return view('admin.system.telegram', [
            'phoneAuth' => SystemSetting::flag('telegram_phone_auth'),
            'loginWidget' => SystemSetting::flag('telegram_login_widget'),
            'botUsername' => TelegramAuth::botUsername(),
            'botTokenSet' => filled(config('services.telegram.bot_token')),
            'widgetEnabled' => SystemSetting::flag('telegram_widget_enabled', true),
            'widgetUrl' => (string) SystemSetting::get('telegram_widget_url', 'https://t.me/santim'),
            'widgetLabel' => (string) SystemSetting::get('telegram_widget_label', 'Chat on Telegram'),
            'smsOtpEnabled' => $sms->enabled(),
            'smsApiKeyConfigured' => $sms->hasApiKey(),
            'loginUrl' => route('login.telegram'),
            'linkedUsers' => User::query()
                ->whereNotNull('telegram_id')
                ->orderByDesc('updated_at')
                ->limit(25)
                ->get(['id', 'name', 'phone', 'telegram_id', 'telegram_username', 'status', 'updated_at']),
        ]);
    }

    private function ensureTelegramSettings(): void
    {
        $defaults = [
            'telegram_phone_auth' => ['0', 'bool', 'Allow register with Telegram phone number'],
            'telegram_login_widget' => ['0', 'bool', 'Enable Telegram Login Widget on login/register'],
            'sms_otp_enabled' => ['0', 'bool', 'Use SMS OTP for registration, password resets, and phone changes'],
            'telegram_bot_username' => ['', 'string', 'Telegram bot username (without @)'],
            'telegram_widget_enabled' => ['1', 'bool', 'Show Telegram sticky chat button'],
            'telegram_widget_url' => ['https://t.me/santim', 'string', 'Telegram sticky button URL'],
            'telegram_widget_label' => ['Chat on Telegram', 'string', 'Telegram sticky button label'],
        ];

        foreach ($defaults as $key => [$value, $type, $label]) {
            $group = $key === 'sms_otp_enabled' ? 'sms' : 'telegram';
            if (! SystemSetting::query()->where('key', $key)->exists()) {
                SystemSetting::put($key, $type === 'bool' ? $value === '1' : $value, $type, $group, $label);
            } else {
                SystemSetting::query()->where('key', $key)->update(['group' => $group]);
            }
        }
    }

    public function updateTelegram(Request $request)
    {
        $data = $request->validate([
            'telegram_bot_username' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_]*$/'],
            'telegram_widget_url' => ['nullable', 'string', 'max:255'],
            'telegram_widget_label' => ['nullable', 'string', 'max:80'],
            'link_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'link_telegram_id' => ['nullable', 'string', 'max:64'],
            'link_telegram_username' => ['nullable', 'string', 'max:64'],
            'unlink_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'sms_api_key' => ['nullable', 'string', 'max:512'],
        ]);

        $sms = app(SmsEthiopiaGateway::class);
        if ($request->boolean('sms_otp_enabled')
            && ! filled($data['sms_api_key'] ?? null)
            && ! $sms->hasApiKey()) {
            return back()->withErrors([
                'sms_api_key' => 'Enter the SMSEthiopia API key before enabling SMS OTP.',
            ])->withInput();
        }

        $sms->storeApiKey($data['sms_api_key'] ?? null);
        SystemSetting::put(
            'sms_otp_enabled',
            $request->boolean('sms_otp_enabled'),
            'bool',
            'sms',
            'Use SMS OTP for registration, password resets, and phone changes',
        );

        SystemSetting::put(
            'telegram_phone_auth',
            $request->boolean('telegram_phone_auth'),
            'bool',
            'telegram',
            'Allow register with Telegram phone number',
        );
        SystemSetting::put(
            'telegram_login_widget',
            $request->boolean('telegram_login_widget'),
            'bool',
            'telegram',
            'Enable Telegram Login Widget on login/register',
        );
        SystemSetting::put(
            'telegram_bot_username',
            ltrim((string) ($data['telegram_bot_username'] ?? ''), '@'),
            'string',
            'telegram',
            'Telegram bot username (without @)',
        );

        SystemSetting::put(
            'telegram_widget_enabled',
            $request->boolean('telegram_widget_enabled'),
            'bool',
            'telegram',
            'Show Telegram sticky chat button',
        );
        SystemSetting::put(
            'telegram_widget_url',
            $data['telegram_widget_url'] ?? '',
            'string',
            'telegram',
            'Telegram sticky button URL',
        );
        SystemSetting::put(
            'telegram_widget_label',
            $data['telegram_widget_label'] ?? 'Chat on Telegram',
            'string',
            'telegram',
            'Telegram sticky button label',
        );

        if (filled($data['unlink_user_id'] ?? null)) {
            User::query()->whereKey($data['unlink_user_id'])->update([
                'telegram_id' => null,
                'telegram_username' => null,
            ]);
        }

        if (filled($data['link_user_id'] ?? null) && filled($data['link_telegram_id'] ?? null)) {
            $telegramId = (string) $data['link_telegram_id'];
            $taken = User::query()
                ->where('telegram_id', $telegramId)
                ->where('id', '!=', $data['link_user_id'])
                ->exists();
            if ($taken) {
                return back()->with('error', 'That Telegram ID is already linked to another account.');
            }

            User::query()->whereKey($data['link_user_id'])->update([
                'telegram_id' => $telegramId,
                'telegram_username' => $data['link_telegram_username'] ?? null,
            ]);
        }

        $this->audit->log('telegram.settings.updated', null, [], [
            'phone_auth' => $request->boolean('telegram_phone_auth'),
            'login_widget' => $request->boolean('telegram_login_widget'),
            'sms_otp_enabled' => $request->boolean('sms_otp_enabled'),
            'bot_username' => ltrim((string) ($data['telegram_bot_username'] ?? ''), '@'),
        ], $request->user());

        return back()->with('success', 'Login and phone verification settings saved.');
    }

    public function updateSettings(Request $request)
    {
        foreach (SystemSetting::query()->whereNotIn('group', ['telegram', 'sms'])->get() as $setting) {
            $value = $request->input('settings.'.$setting->key);
            if ($setting->type === 'bool') {
                SystemSetting::put($setting->key, $request->boolean('settings.'.$setting->key), 'bool', $setting->group, $setting->label);
            } elseif ($value !== null) {
                SystemSetting::put($setting->key, $value, $setting->type, $setting->group, $setting->label);
            }
        }

        $this->audit->log('settings.updated', null, [], $request->input('settings', []), $request->user());

        return back()->with('success', 'Settings saved.');
    }

    public function updateMethod(Request $request, PaymentMethod $method)
    {
        if ($method->driver === 'sandbox' && ! app()->environment(['local', 'testing'])) {
            return back()->with('error', 'Sandbox checkout stays disabled outside local development.');
        }

        if ($method->driver === 'chapa' && $request->boolean('enabled') && ! config('santim.chapa.secret')) {
            return back()->with('error', 'Set CHAPA_SECRET_KEY in the environment before enabling Chapa.');
        }

        if ($method->driver === 'starpay' && $request->boolean('enabled') && ! StarPaySettings::isConfigured()) {
            return back()->with('error', 'Save the StarPay secret key under Payment methods before enabling StarPay.');
        }

        $data = $request->validate([
            'fee_percent' => ['required', 'numeric', 'min:0'],
            'fee_flat' => ['required', 'numeric', 'min:0'],
            'instructions' => ['nullable', 'string', 'max:2000'],
        ]);

        $method->fill($data + ['enabled' => $request->boolean('enabled')])->save();
        $this->audit->log('payment_method.updated', $method, [], ['enabled' => $method->enabled], $request->user());

        return back()->with('success', 'Payment method updated. Secrets stay in the environment file.');
    }

    public function audit(Request $request)
    {
        $filters = AdminListFilters::validated($request, [
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'category' => ['nullable', 'in:all,system,auctions,users,finance,support,other'],
        ]);
        $category = (string) ($filters['category'] ?? 'all');
        $term = AdminListFilters::term($filters);

        $logs = AuditLog::query()
            ->with('user')
            ->when(filled($filters['user_id'] ?? null), fn ($query) => $query->where('user_id', (int) $filters['user_id']))
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->when($category !== 'all', function ($query) use ($category): void {
                $known = ['settings.', 'payment_method.', 'content.', 'category.', 'auction.', 'bid.', 'result.', 'user.', 'identity.', 'wallet.', 'payment.', 'settlement.', 'refund.', 'delivery.', 'ticket.', 'media.'];

                if ($category === 'other') {
                    $query->where(function ($other) use ($known): void {
                        foreach ($known as $prefix) {
                            $other->where('action', 'not like', $prefix.'%');
                        }
                    });

                    return;
                }

                $prefixes = match ($category) {
                    'system' => ['settings.', 'payment_method.', 'content.', 'category.'],
                    'auctions' => ['auction.', 'bid.', 'result.'],
                    'users' => ['user.', 'identity.'],
                    'finance' => ['wallet.', 'payment.', 'settlement.', 'refund.', 'delivery.'],
                    'support' => ['ticket.', 'media.'],
                    default => [],
                };

                $query->where(function ($inner) use ($prefixes): void {
                    foreach ($prefixes as $prefix) {
                        $inner->orWhere('action', 'like', $prefix.'%');
                    }
                });
            })
            ->when($term, function ($query) use ($term): void {
                $query->where(function ($inner) use ($term): void {
                    $inner->where('action', 'like', $term)
                        ->orWhere('ip_address', 'like', $term)
                        ->orWhere('after', 'like', $term)
                        ->orWhere('before', 'like', $term)
                        ->orWhereHas('user', function ($user) use ($term): void {
                            $user->where('name', 'like', $term)
                                ->orWhere('phone', 'like', $term)
                                ->orWhere('email', 'like', $term);
                        });
                });
            })
            ->latest('created_at')
            ->paginate(40)
            ->withQueryString();

        $admins = User::query()
            ->whereHas('roles', fn ($query) => $query->whereIn('slug', ['admin', 'finance', 'support']))
            ->orderBy('name')
            ->get(['id', 'name', 'phone']);

        return view('admin.system.audit', [
            'logs' => $logs,
            'filters' => AdminListFilters::bag($filters, ['q', 'from', 'to', 'user_id', 'category']),
            'admins' => $admins,
            'categories' => [
                'all' => 'All changes',
                'system' => 'System changes',
                'auctions' => 'Auctions & bids',
                'users' => 'Users',
                'finance' => 'Wallet & payments',
                'support' => 'Support & media',
                'other' => 'Other',
            ],
        ]);
    }

    public function errorLogs(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:160'],
            'provider' => ['nullable', 'string', 'max:100'],
            'severity' => ['nullable', 'string', 'max:32'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'sort' => ['nullable', 'in:occurred_at,severity,module'],
            'dir' => ['nullable', 'in:asc,desc'],
        ]);
        $sort = $filters['sort'] ?? 'occurred_at';
        $dir = $filters['dir'] ?? 'desc';
        $logs = ApplicationErrorLog::query()
            ->when(filled($filters['q'] ?? null), function ($query) use ($filters): void {
                $term = '%'.trim((string) $filters['q']).'%';
                $query->where(function ($inner) use ($term): void {
                    $inner->where('message', 'like', $term)
                        ->orWhere('exception_class', 'like', $term)
                        ->orWhere('payment_reference', 'like', $term)
                        ->orWhere('request_url', 'like', $term);
                });
            })
            ->when(filled($filters['provider'] ?? null), fn ($query) => $query->where('provider', $filters['provider']))
            ->when(filled($filters['severity'] ?? null), fn ($query) => $query->where('severity', $filters['severity']))
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('occurred_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('occurred_at', '<=', $filters['to']))
            ->orderBy($sort, $dir)
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.system.error-logs', [
            'logs' => $logs,
            'filters' => $filters,
            'providers' => ApplicationErrorLog::query()->whereNotNull('provider')->distinct()->orderBy('provider')->pluck('provider'),
            'severities' => ApplicationErrorLog::query()->select('severity')->distinct()->orderBy('severity')->pluck('severity'),
        ]);
    }

    public function showErrorLog(ApplicationErrorLog $errorLog)
    {
        return view('admin.system.error-log-show', ['errorLog' => $errorLog]);
    }

    public function tickets(Request $request)
    {
        $tab = $request->string('status')->toString() ?: 'open';
        if (! in_array($tab, ['open', 'closed', 'answered', 'all'], true)) {
            $tab = 'open';
        }

        $query = SupportTicket::query()->with('user')->latest();
        $query = match ($tab) {
            'closed' => $query->where('status', 'closed'),
            'answered' => $query->where('status', 'answered'),
            'all' => $query,
            default => $query->where('status', 'open'),
        };

        return view('admin.operations.tickets', [
            'tickets' => $query->paginate(20)->withQueryString(),
            'tab' => $tab,
            'counts' => [
                'open' => SupportTicket::query()->where('status', 'open')->count(),
                'closed' => SupportTicket::query()->where('status', 'closed')->count(),
                'answered' => SupportTicket::query()->where('status', 'answered')->count(),
                'all' => SupportTicket::query()->count(),
            ],
        ]);
    }

    public function showTicket(SupportTicket $ticket)
    {
        $ticket->load(['user', 'messages.user']);

        return view('admin.operations.ticket-show', ['ticket' => $ticket]);
    }

    public function updateTicket(Request $request, SupportTicket $ticket)
    {
        $data = $request->validate([
            'status' => ['required', 'in:open,answered,closed'],
            'priority' => ['nullable', 'in:low,normal,high'],
        ]);

        $ticket->fill($data)->save();
        $this->audit->log('ticket.updated', $ticket, [], $data, $request->user());

        return back()->with('success', 'Ticket updated.');
    }

    public function deleteClosedTickets(Request $request)
    {
        $data = $request->validate([
            'ticket_ids' => ['required', 'array', 'min:1', 'max:100'],
            'ticket_ids.*' => ['required', 'integer', 'distinct', 'exists:support_tickets,id'],
        ]);
        $ids = array_map('intval', $data['ticket_ids']);

        $deleted = \Illuminate\Support\Facades\DB::transaction(function () use ($ids, $request): int {
            $tickets = SupportTicket::query()
                ->whereIn('id', $ids)
                ->where('status', 'closed')
                ->lockForUpdate()
                ->get();

            if ($tickets->count() !== count($ids)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'ticket_ids' => 'Only closed support tickets can be deleted. Refresh the list and try again.',
                ]);
            }

            foreach ($tickets as $ticket) {
                $before = [
                    'reference' => $ticket->reference,
                    'status' => $ticket->status,
                    'user_id' => $ticket->user_id,
                ];
                $ticket->delete();
                $this->audit->log('ticket.deleted', $ticket, $before, [], $request->user());
            }

            return $tickets->count();
        });

        return back()->with('success', $deleted.' closed ticket(s) and their attachments deleted.');
    }

    public function reports(Request $request)
    {
        $report = $request->string('report')->toString() ?: 'overview';
        if (! in_array($report, ['overview', 'participants', 'bids', 'auctions', 'wallet', 'winners', 'bonuses'], true)) {
            $report = 'overview';
        }

        $range = $this->reports->resolveRange(
            $request->string('from')->toString() ?: null,
            $request->string('to')->toString() ?: null,
        );
        $payload = $this->reports->build($range['from'], $range['to'], $report);

        return view('admin.system.reports', [
            'report' => $report,
            'from' => $range['from']->toDateString(),
            'to' => $range['to']->toDateString(),
            'summary' => $payload['summary'],
            'charts' => $payload['charts'],
            'columns' => $payload['columns'],
            'records' => $payload['records'],
            'customerFunds' => Wallet::query()->sum('available_balance'),
        ]);
    }

    public function export(Request $request, string $type)
    {
        $report = in_array($type, ['overview', 'participants', 'bids', 'auctions', 'wallet', 'winners', 'bonuses', 'users', 'ledger'], true)
            ? ($type === 'users' ? 'participants' : ($type === 'ledger' ? 'wallet' : $type))
            : 'overview';

        $range = $this->reports->resolveRange(
            $request->string('from')->toString() ?: null,
            $request->string('to')->toString() ?: null,
        );
        $rows = $this->reports->exportRows($range['from'], $range['to'], $report);
        $filename = 'santim-'.$report.'-'.$range['from']->format('Ymd').'-'.$range['to']->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $rows['columns']);
            foreach ($rows['records'] as $record) {
                fputcsv($out, array_map(fn ($cell) => csv_cell($cell), $record));
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function backups()
    {
        $files = collect(glob(storage_path('app/private/backups/*.sql')) ?: [])->map(fn ($path) => [
            'name' => basename($path),
            'size' => filesize($path),
            'time' => filemtime($path),
        ])->sortByDesc('time')->values();

        return view('admin.system.backups', ['files' => $files]);
    }

    public function runBackup()
    {
        $exit = Artisan::call('system:backup-database');
        $output = trim(Artisan::output());

        return back()->with($exit === 0 ? 'success' : 'error', $output ?: 'Backup command finished.');
    }
}
