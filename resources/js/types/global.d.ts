import type { Auth, ColorScheme, Locale, LocaleOption } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            color_scheme: ColorScheme;
            active_color_scheme: ColorScheme;
            locale: Locale;
            locales: LocaleOption[];
            translations: Record<string, string>;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
        flashDataType: {
            success?: string;
            warning?: string;
        };
    }
}
