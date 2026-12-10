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
 * The starting blog of a fresh install: one category with two published posts and the heading of
 * the home page section, so the blog and that section are not empty. A shop that already has a post is left alone.
 */
class M4pBlogSeed
{
    private const CATEGORY = [
        'pl' => ['name' => 'Porady', 'description' => '<p>Jak zamawiać, płacić i zwracać towar w naszym sklepie.</p>'],
        'en' => ['name' => 'Guides', 'description' => '<p>How to order, pay and return goods in our store.</p>'],
    ];

    /** The home page section: its heading and the intro beside the posts. */
    private const HOME = [
        'pl' => ['M4P_BLOG_HOME_TITLE' => 'Blog', 'M4P_BLOG_HOME_INTRO_TITLE' => 'Porady dla klientów', 'M4P_BLOG_HOME_INTRO' => 'Jak zamawiać, płacić i zwracać towar.'],
        'en' => ['M4P_BLOG_HOME_TITLE' => 'Blog', 'M4P_BLOG_HOME_INTRO_TITLE' => 'Customer guides', 'M4P_BLOG_HOME_INTRO' => 'How to order, pay and return goods.'],
    ];

    /** Posts per language: Polish for a Polish language, English for every other one. */
    private const POSTS = [
        [
            'image' => 'blog-1.jpg',
            'days_ago' => 3,
            'pl' => [
                'title' => 'Jak złożyć pierwsze zamówienie',
                'excerpt' => 'Konto, koszyk i kasa: co przygotować i ile to trwa.',
                'intro' => '<p>Pierwsze zamówienie zajmuje kilka minut. Wystarczy adres dostawy, a firma podaje jeszcze NIP do faktury.</p>',
                'steps_title' => 'Krok po kroku',
                'steps' => [
                    'Dodaj produkty do koszyka z listy albo z karty produktu.',
                    'W koszyku sprawdź ilości i koszt dostawy.',
                    'Na stronie kasy podaj adres, wybierz dostawę i płatność.',
                    'Potwierdzenie zamówienia przyjdzie na adres e-mail podany w zamówieniu.',
                ],
            ],
            'en' => [
                'title' => 'How to place your first order',
                'excerpt' => 'Account, cart and checkout: what to prepare and how long it takes.',
                'intro' => '<p>The first order takes a few minutes. All you need is a delivery address; a business also gives its tax number for the invoice.</p>',
                'steps_title' => 'Step by step',
                'steps' => [
                    'Add products to the cart from the list or from the product page.',
                    'Check the quantities and the delivery cost in the cart.',
                    'On the checkout page, enter the address and choose delivery and payment.',
                    'The order confirmation arrives at the e-mail address given in the order.',
                ],
            ],
        ],
        [
            'image' => 'blog-2.jpg',
            'days_ago' => 1,
            'pl' => [
                'title' => 'Zwrot towaru kupionego przez internet',
                'excerpt' => 'Kiedy możesz odstąpić od umowy, jak odesłać paczkę i kiedy wróci zapłata.',
                'intro' => '<p>Konsument może odstąpić od umowy zawartej przez internet w ciągu 14 dni od odbioru towaru, bez podawania przyczyny.</p>',
                'steps_title' => 'Jak zwrócić towar',
                'steps' => [
                    'Napisz do nas przez formularz kontaktowy i podaj numer zamówienia.',
                    'Odeślij towar w ciągu 14 dni od zgłoszenia.',
                    'Zwrot zapłaty dostaniesz tą samą metodą, którą zapłacono za zamówienie.',
                ],
            ],
            'en' => [
                'title' => 'Returning goods bought online',
                'excerpt' => 'When you can withdraw from the contract, how to send the parcel back and when the payment returns.',
                'intro' => '<p>A consumer may withdraw from a contract made online within 14 days of receiving the goods, without giving a reason.</p>',
                'steps_title' => 'How to return goods',
                'steps' => [
                    'Write to us through the contact form and give the order number.',
                    'Send the goods back within 14 days of your notice.',
                    'The payment is refunded with the method used to pay for the order.',
                ],
            ],
        ],
    ];

    /** @return int posts created */
    public static function run(int $idShop): int
    {
        $hasPosts = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . M4pBlogPost::TABLE . '` WHERE `id_shop` = ' . $idShop,
        );
        if ($hasPosts > 0) {
            return 0;
        }

        $languages = Language::getLanguages(false);
        $idCategory = self::addCategory($idShop, $languages);
        if ($idCategory === 0) {
            return 0;
        }

        self::homeTexts($languages);
        $created = 0;
        foreach (self::POSTS as $definition) {
            if (self::addPost($idShop, $idCategory, $definition, $languages)) {
                ++$created;
            }
        }

        return $created;
    }

    /**
     * @param array<int, array<string, mixed>> $languages
     */
    private static function addCategory(int $idShop, array $languages): int
    {
        $category = new M4pBlogCategory();
        $category->id_shop = $idShop;
        foreach ($languages as $language) {
            $idLang = (int) $language['id_lang'];
            $texts = self::CATEGORY[self::iso($language)];
            $category->name[$idLang] = $texts['name'];
            $category->description[$idLang] = $texts['description'];
            $category->link_rewrite[$idLang] = Tools::str2url($texts['name']);
        }

        return $category->add() ? (int) $category->id : 0;
    }

    /**
     * @param array<string, mixed> $definition
     * @param array<int, array<string, mixed>> $languages
     */
    private static function addPost(int $idShop, int $idCategory, array $definition, array $languages): bool
    {
        $image = M4pBlogImage::importFile(__DIR__ . '/../views/img/seed/' . $definition['image']);

        $post = new M4pBlogPost();
        $post->id_shop = $idShop;
        $post->status = M4pBlogPost::STATUS_PUBLISHED;
        $post->date_published = date('Y-m-d H:i:s', strtotime('-' . (int) $definition['days_ago'] . ' days'));
        $post->id_category_default = $idCategory;
        $post->image = $image;
        foreach ($languages as $language) {
            $idLang = (int) $language['id_lang'];
            $texts = $definition[self::iso($language)];
            $content = M4pBlogContent::encode([
                ['type' => 'html', 'active' => true, 'settings' => [], 'data' => ['body' => $texts['intro']]],
                ['type' => 'steps', 'active' => true, 'settings' => [], 'data' => ['title' => $texts['steps_title'], 'steps' => $texts['steps']]],
            ]);
            $post->title[$idLang] = $texts['title'];
            $post->excerpt[$idLang] = $texts['excerpt'];
            $post->content[$idLang] = $content;
            $post->meta_description[$idLang] = $texts['excerpt'];
            $post->link_rewrite[$idLang] = Tools::str2url($texts['title']);
            $post->reading_time = max(1, M4pBlogContent::readingTime($content));
        }

        if (!$post->add()) {
            if ($image !== '') {
                M4pBlogImage::delete($image);
            }

            return false;
        }
        $post->setCategories([$idCategory]);

        return true;
    }

    /**
     * @param array<int, array<string, mixed>> $languages
     */
    private static function homeTexts(array $languages): void
    {
        if (trim((string) Configuration::get('M4P_BLOG_HOME_TITLE', (int) Configuration::get('PS_LANG_DEFAULT'))) !== '') {
            return;
        }
        foreach (array_keys(self::HOME['en']) as $key) {
            $values = [];
            foreach ($languages as $language) {
                $values[(int) $language['id_lang']] = self::HOME[self::iso($language)][$key];
            }
            Configuration::updateValue($key, $values);
        }
    }

    /** @param array<string, mixed> $language */
    private static function iso(array $language): string
    {
        return $language['iso_code'] === 'pl' ? 'pl' : 'en';
    }
}
