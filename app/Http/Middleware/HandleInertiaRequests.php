<?php

namespace App\Http\Middleware;

use App\Enums\AppIconPosition;
use App\Enums\ColorScheme;
use App\Enums\Locale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $user?->loadMissing('permissionGroup');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'icon_position' => (AppIconPosition::tryFrom((string) config('app.icon_position')) ?? AppIconPosition::Start)->value,
            'color_scheme' => ($user === null ? ColorScheme::Light : $user->color_scheme)->value,
            'active_color_scheme' => ($user === null ? ColorScheme::Light : $user->activeColorScheme())->value,
            'locale' => app()->getLocale(),
            'locales' => array_map(
                fn (Locale $locale): array => ['value' => $locale->value, 'label' => $locale->label()],
                Locale::cases(),
            ),
            'translations' => $this->translations(app()->getLocale()),
            'auth' => [
                'user' => $user === null ? null : [
                    'id' => $user->id,
                    'name' => $user->name,
                    'surname' => $user->surname,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'locale' => $user->locale->value,
                    'permission_group' => $user->permissionGroup?->name,
                    'permissions' => $user->permissionValues(),
                ],
            ],
        ];
    }

    /**
     * The dictionary of the frontend: `lang/{locale}.json`, with the missing keys taken from the fallback locale.
     *
     * @return array<string, string>
     */
    private function translations(string $locale): array
    {
        $loader = Lang::getLoader();

        return array_replace(
            $loader->load((string) config('app.fallback_locale'), '*', '*'),
            $loader->load($locale, '*', '*'),
        );
    }
}
