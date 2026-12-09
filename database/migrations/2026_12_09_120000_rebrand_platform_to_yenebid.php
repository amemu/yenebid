<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $replacements = [
            '5Santim' => 'YeneBid',
            '5santim' => 'yenebid',
            '5SANTIM' => 'YENEBID',
            'support@santim.test' => 'support@yenebid.test',
            'noreply@santim.test' => 'noreply@yenebid.test',
        ];

        $settingKeys = [
            'platform_name',
            'support_email',
            'bank_transfer_instructions',
            'seo_default_title',
            'seo_default_description',
            'seo_default_keywords',
            'seo_default_image',
        ];

        foreach ($settingKeys as $key) {
            $row = DB::table('system_settings')->where('key', $key)->first();
            if (! $row || ! is_string($row->value ?? null)) {
                continue;
            }

            $value = $row->value;
            foreach ($replacements as $from => $to) {
                $value = str_replace($from, $to, $value);
            }

            if ($key === 'platform_name') {
                $value = 'YeneBid';
            }

            if ($key === 'seo_default_image' && str_contains($value, 'logo-color')) {
                $value = rtrim((string) config('app.url'), '/').'/images/brand/favicon-64x64.png';
            }

            if ($value !== $row->value) {
                DB::table('system_settings')->where('key', $key)->update([
                    'value' => $value,
                    'updated_at' => now(),
                ]);
            }
        }

        if (DB::getSchemaBuilder()->hasTable('contents')) {
            $columns = [
                'title', 'title_am', 'body', 'body_am',
                'seo_title', 'seo_title_am',
                'seo_description', 'seo_description_am',
                'seo_keywords', 'seo_keywords_am',
            ];

            $rows = DB::table('contents')->get(['id', ...$columns]);
            foreach ($rows as $row) {
                $updates = [];
                foreach ($columns as $column) {
                    $current = $row->{$column} ?? null;
                    if (! is_string($current) || $current === '') {
                        continue;
                    }

                    $next = $current;
                    foreach ($replacements as $from => $to) {
                        $next = str_replace($from, $to, $next);
                    }

                    if ($next !== $current) {
                        $updates[$column] = $next;
                    }
                }

                if ($updates !== []) {
                    $updates['updated_at'] = now();
                    DB::table('contents')->where('id', $row->id)->update($updates);
                }
            }
        }

        if (DB::getSchemaBuilder()->hasTable('roles')) {
            $roles = DB::table('roles')
                ->where(function ($query): void {
                    $query->where('name', 'like', '%5Santim%')
                        ->orWhere('name', 'like', '%5santim%');
                })
                ->orderBy('id')
                ->get(['id', 'name']);

            foreach ($roles as $role) {
                $name = $role->name;
                foreach ($replacements as $from => $to) {
                    $name = str_replace($from, $to, $name);
                }
                if ($name !== $role->name) {
                    DB::table('roles')->where('id', $role->id)->update([
                        'name' => $name,
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Irreversible content rebrand.
    }
};
