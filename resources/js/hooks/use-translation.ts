import { usePage } from '@inertiajs/react';
import type en from '../../../lang/en.json';
import type { Locale } from '@/types';

type Dictionary = typeof en;
type PluralSuffix = '_one' | '_few' | '_many' | '_other';

/**
 * Every key of `lang/en.json`, so an unknown key is a TypeScript error. The
 * forms of a plural (`count.events_one`, `count.events_other`) are addressed by
 * their base key (`count.events`).
 */
export type TranslationKey = {
    [K in keyof Dictionary]: K extends `${infer Base}${PluralSuffix}`
        ? Base
        : K;
}[keyof Dictionary];

export type TranslationParams = Record<string, string | number>;

/** The BCP 47 tags `Intl` uses for each language of the application. */
export const intlLocales: Record<Locale, string> = {
    cs: 'cs-CZ',
    en: 'en-US',
};

/**
 * Looks a key up in the dictionary. With a numeric `count` parameter the plural
 * form of the language is used (`key_one`, `key_few`, `key_other`, chosen by
 * `Intl.PluralRules`; Czech has `one` for 1, `few` for 2-4 and `other` for the
 * rest), then `key_other`, then the plain key. `{name}` placeholders are
 * replaced by the parameters. A missing key returns the key itself.
 */
export function translate(
    dictionary: Record<string, string>,
    locale: Locale,
    key: string,
    params?: TranslationParams,
): string {
    let template: string | undefined;

    if (typeof params?.count === 'number') {
        const category = new Intl.PluralRules(intlLocales[locale]).select(
            params.count,
        );

        template =
            dictionary[`${key}_${category}`] ?? dictionary[`${key}_other`];
    }

    template ??= dictionary[key];

    if (template === undefined) {
        if (import.meta.env.DEV) {
            console.warn(`Missing translation "${key}" for "${locale}".`);
        }

        return key;
    }

    return template.replace(/\{(\w+)\}/g, (placeholder, name: string) =>
        params !== undefined && name in params
            ? String(params[name])
            : placeholder,
    );
}

/**
 * The translation function and the locale aware formatters for the active
 * language of the signed in user (or the default language for guests). The
 * language and its dictionary are shared by the server with every page.
 */
export function useTranslation() {
    const { locale, translations } = usePage().props;
    const intlLocale = intlLocales[locale];

    return {
        locale,
        t: (key: TranslationKey, params?: TranslationParams): string =>
            translate(translations, locale, key, params),
        formatDate: (
            value: string | Date,
            options?: Intl.DateTimeFormatOptions,
        ): string => new Date(value).toLocaleDateString(intlLocale, options),
        formatDateTime: (
            value: string | Date,
            options?: Intl.DateTimeFormatOptions,
        ): string => new Date(value).toLocaleString(intlLocale, options),
        formatNumber: (
            value: number,
            options?: Intl.NumberFormatOptions,
        ): string => new Intl.NumberFormat(intlLocale, options).format(value),
    };
}
