<?php

/**
 * m4p_blog
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The starting texts of the blog pages: Polish for a Polish language, English for every other one.
 * A language that already has a text keeps it.
 */
class M4pBlogTexts
{
    private const TEXTS = [
        'pl' => [
            'M4P_BLOG_TITLE' => 'Blog',
            'M4P_BLOG_META_DESCRIPTION' => 'Wpisy, poradniki i aktualności sklepu.',
            'M4P_BLOG_HOME_LINK_TEXT' => 'Wszystkie wpisy',
            'M4P_BLOG_PRODUCTS_TITLE' => 'Produkty z wpisu',
            'M4P_BLOG_PRODUCTS_LINK_TEXT' => 'Cały katalog',
            'M4P_BLOG_RELATED_TITLE' => 'Więcej z bloga',
        ],
        'en' => [
            'M4P_BLOG_TITLE' => 'Blog',
            'M4P_BLOG_META_DESCRIPTION' => 'Posts, guides and news of the shop.',
            'M4P_BLOG_HOME_LINK_TEXT' => 'All posts',
            'M4P_BLOG_PRODUCTS_TITLE' => 'Products from this post',
            'M4P_BLOG_PRODUCTS_LINK_TEXT' => 'Whole catalogue',
            'M4P_BLOG_RELATED_TITLE' => 'More from the blog',
        ],
    ];

    /** @return string[] */
    public static function keys(): array
    {
        return array_keys(self::TEXTS['en']);
    }

    /** The starting text of a key for a language ISO code. */
    public static function text(string $key, string $iso): string
    {
        return self::TEXTS[$iso === 'pl' ? 'pl' : 'en'][$key] ?? '';
    }

    /** @return bool false when a setting could not be saved */
    public static function run(): bool
    {
        $languages = Language::getLanguages(false);
        foreach (self::keys() as $key) {
            $values = [];
            foreach ($languages as $language) {
                $idLang = (int) $language['id_lang'];
                $current = Configuration::hasKey($key, $idLang) ? (string) Configuration::get($key, $idLang) : null;
                $values[$idLang] = $current ?? self::text($key, (string) $language['iso_code']);
            }
            if (!Configuration::updateValue($key, $values)) {
                return false;
            }
        }

        return true;
    }
}
