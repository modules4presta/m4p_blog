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

require_once __DIR__ . '/classes/M4pBlogCanonical.php';
require_once __DIR__ . '/classes/M4pBlogHtml.php';
require_once __DIR__ . '/classes/M4pBlogImage.php';
require_once __DIR__ . '/classes/M4pBlogFile.php';
require_once __DIR__ . '/classes/M4pBlogRedirect.php';
require_once __DIR__ . '/classes/Block/M4pBlogBlock.php';
require_once __DIR__ . '/classes/Block/M4pBlogHtmlBlock.php';
require_once __DIR__ . '/classes/Block/M4pBlogFactsBlock.php';
require_once __DIR__ . '/classes/Block/M4pBlogListBlock.php';
require_once __DIR__ . '/classes/Block/M4pBlogStepsBlock.php';
require_once __DIR__ . '/classes/Block/M4pBlogNoteBlock.php';
require_once __DIR__ . '/classes/Block/M4pBlogFaqBlock.php';
require_once __DIR__ . '/classes/Block/M4pBlogFileBlock.php';
require_once __DIR__ . '/classes/Block/M4pBlogBlocks.php';
require_once __DIR__ . '/classes/M4pBlogContent.php';
require_once __DIR__ . '/classes/M4pBlogPost.php';
require_once __DIR__ . '/classes/M4pBlogCategory.php';
require_once __DIR__ . '/classes/M4pBlogAuthor.php';
require_once __DIR__ . '/classes/M4pBlogSeed.php';
require_once __DIR__ . '/classes/M4pBlogTexts.php';

class M4p_Blog extends Module
{
    public const CONFIG_ACTIVE = 'M4P_BLOG_ACTIVE';
    public const CONFIG_PER_PAGE = 'M4P_BLOG_PER_PAGE';
    public const CONFIG_HOME_COUNT = 'M4P_BLOG_HOME_COUNT';
    public const CONFIG_HOME_CATEGORY = 'M4P_BLOG_HOME_CATEGORY';
    public const CONFIG_INTRO = 'M4P_BLOG_INTRO';
    public const CONFIG_RELATED_COUNT = 'M4P_BLOG_RELATED_COUNT';
    /** Translatable texts of the home page block, stored per language. */
    public const CONFIG_HOME_TEXTS = ['M4P_BLOG_HOME_TITLE', 'M4P_BLOG_HOME_INTRO_TITLE', 'M4P_BLOG_HOME_INTRO'];

    /**
     * Segments of the friendly URLs. Module routes are the same in every language of the shop
     * (Dispatcher::loadRoutes), so they are constants, not translated strings.
     */
    public const ROUTE_BASE = 'blog';
    public const ROUTE_CATEGORY = 'category';
    public const ROUTE_AUTHOR = 'author';

    public const HOOK_JSONLD = 'displayM4pBlogJsonLd';
    public const HOOK_POST_AFTER_CONTENT = 'displayM4pBlogPostAfterContent';

    public const TAB_PARENT = 'AdminM4pBlog';
    public const TAB_POST = 'AdminM4pBlogPost';
    public const TAB_CATEGORY = 'AdminM4pBlogCategory';
    public const TAB_AUTHOR = 'AdminM4pBlogAuthor';

    private const CONTROLLERS = ['list', 'category', 'author', 'post'];
    private const PAGE_ID = 'm4p-blog';
    private const SUBMIT = 'submitM4pBlog';
    private const CORE_MODULE = 'm4p_core';
    /** Number settings with their range. */
    private const NUMBERS = [
        self::CONFIG_PER_PAGE => [1, 100],
        self::CONFIG_HOME_COUNT => [0, 12],
        self::CONFIG_RELATED_COUNT => [0, 6],
    ];

    public function __construct()
    {
        $this->name = 'm4p_blog';
        $this->tab = 'content_management';
        $this->version = '1.6.0';
        $this->author = 'Modules4Presta';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => _PS_VERSION_];

        parent::__construct();

        $this->displayName = $this->trans('Blog', [], 'Modules.M4pblog.Admin');
        $this->description = $this->trans(
            'Shop blog with posts built from content blocks, categories and authors.',
            [],
            'Modules.M4pblog.Admin',
        );
    }

    public function isUsingNewTranslationSystem(): bool
    {
        return true;
    }

    public function install(): bool
    {
        return parent::install()
            && $this->runSql('install')
            && $this->installHooks()
            && $this->registerHook(['moduleRoutes', 'header', 'actionAdminControllerSetMedia', 'displayHome'])
            && $this->installTabs()
            && Configuration::updateValue(self::CONFIG_ACTIVE, 1)
            && Configuration::updateValue(self::CONFIG_PER_PAGE, 9)
            && Configuration::updateValue(self::CONFIG_HOME_COUNT, 2)
            && Configuration::updateValue(self::CONFIG_RELATED_COUNT, 3)
            && M4pBlogTexts::run()
            && $this->seed();
    }

    /** Starting posts for every shop; a shop whose posts could not be added still gets the module. */
    private function seed(): bool
    {
        foreach (Shop::getShops(false, null, true) as $idShop) {
            M4pBlogSeed::run((int) $idShop);
        }

        return true;
    }

    public function uninstall(): bool
    {
        Configuration::deleteByName(self::CONFIG_ACTIVE);
        Configuration::deleteByName(self::CONFIG_PER_PAGE);
        Configuration::deleteByName(self::CONFIG_HOME_COUNT);
        Configuration::deleteByName(self::CONFIG_HOME_CATEGORY);
        Configuration::deleteByName(self::CONFIG_RELATED_COUNT);
        foreach (self::textKeys() as $key) {
            Configuration::deleteByName($key);
        }

        return $this->uninstallTabs() && $this->runSql('uninstall') && parent::uninstall();
    }

    public function getContent(): string
    {
        if (Tools::isSubmit(self::SUBMIT)) {
            $this->saveSettings();
            Tools::redirectAdmin($this->adminUrl(['saved' => 1]));
        }
        $alerts = [];
        if (Tools::getValue('saved')) {
            $alerts[] = ['type' => 'success', 'text' => $this->trans('Settings saved.', [], 'Modules.M4pblog.Admin')];
        }

        $controller = $this->context->controller;
        $controller->addCSS($this->_path . 'views/css/m4p-admin.css?v=' . filemtime(__DIR__ . '/views/css/m4p-admin.css'), 'all');
        $controller->addJS($this->_path . 'views/js/m4p-admin.js?v=' . filemtime(__DIR__ . '/views/js/m4p-admin.js'));
        $this->context->smarty->assign('m4p_page', $this->adminPage($alerts));

        return $this->context->smarty->fetch(__DIR__ . '/views/templates/admin/m4p-admin/page.tpl');
    }

    private function adminUrl(array $params = []): string
    {
        return $this->context->link->getAdminLink('AdminModules', true, [], array_merge(['configure' => $this->name], $params));
    }

    private function saveSettings(): void
    {
        Configuration::updateValue(self::CONFIG_ACTIVE, (int) (bool) Tools::getValue(self::CONFIG_ACTIVE));
        foreach (self::NUMBERS as $key => [$min, $max]) {
            Configuration::updateValue($key, max($min, min($max, (int) Tools::getValue($key))));
        }
        $category = (int) Tools::getValue(self::CONFIG_HOME_CATEGORY);
        $known = array_map('intval', array_column(M4pBlogCategory::getTree((int) $this->context->shop->id, (int) $this->context->language->id), 'id_m4p_blog_category'));
        Configuration::updateValue(self::CONFIG_HOME_CATEGORY, in_array($category, $known, true) ? $category : 0);
        foreach (self::textKeys() as $key) {
            $values = [];
            foreach (Language::getIDs(false) as $idLang) {
                $values[(int) $idLang] = trim((string) Tools::getValue($key . '_' . $idLang));
            }
            Configuration::updateValue($key, $values);
        }
    }

    /** A text of the blog pages in a language; the starting text until the 1.6.0 upgrade has saved the texts. */
    public function blogText(string $key, ?int $idLang = null): string
    {
        $idLang = $idLang ?? (int) $this->context->language->id;
        if (in_array($key, M4pBlogTexts::keys(), true) && !Configuration::hasKey($key, $idLang)) {
            return M4pBlogTexts::text($key, (string) Language::getIsoById($idLang));
        }

        return trim((string) Configuration::get($key, $idLang));
    }

    public function postsPerPage(): int
    {
        return max(1, (int) Configuration::get(self::CONFIG_PER_PAGE));
    }

    public function isBlogActive(): bool
    {
        return (bool) Configuration::get(self::CONFIG_ACTIVE);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function hookModuleRoutes(): array
    {
        $rewrite = ['regexp' => '[_a-zA-Z0-9\pL\pS-]+', 'param' => 'rewrite'];
        $params = ['fc' => 'module', 'module' => $this->name];

        return [
            'module-' . $this->name . '-list' => [
                'controller' => 'list',
                'rule' => self::ROUTE_BASE,
                'keywords' => [],
                'params' => $params,
            ],
            'module-' . $this->name . '-category' => [
                'controller' => 'category',
                'rule' => self::ROUTE_BASE . '/' . self::ROUTE_CATEGORY . '/{rewrite}',
                'keywords' => ['rewrite' => $rewrite],
                'params' => $params,
            ],
            'module-' . $this->name . '-author' => [
                'controller' => 'author',
                'rule' => self::ROUTE_BASE . '/' . self::ROUTE_AUTHOR . '/{rewrite}',
                'keywords' => ['rewrite' => $rewrite],
                'params' => $params,
            ],
            'module-' . $this->name . '-post' => [
                'controller' => 'post',
                'rule' => self::ROUTE_BASE . '/{rewrite}',
                'keywords' => ['rewrite' => $rewrite],
                'params' => $params,
            ],
        ];
    }

    public function hookDisplayHome(): string
    {
        $count = (int) Configuration::get(self::CONFIG_HOME_COUNT);
        if (!$this->isBlogActive() || $count < 1) {
            return '';
        }
        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;
        $filters = ['limit' => $count];
        $idCategory = (int) Configuration::get(self::CONFIG_HOME_CATEGORY);
        if ($idCategory > 0) {
            $filters['category'] = $idCategory;
        }
        $posts = array_map(
            fn (array $row): array => $this->presentPost($row, $idLang),
            M4pBlogPost::getPosts($idShop, $idLang, $filters),
        );
        if ($posts === []) {
            return '';
        }

        $this->context->smarty->assign([
            'm4pBlogHome' => [
                'title' => $this->blogText('M4P_BLOG_HOME_TITLE', $idLang),
                'intro_title' => $this->blogText('M4P_BLOG_HOME_INTRO_TITLE', $idLang),
                'intro' => $this->blogText('M4P_BLOG_HOME_INTRO', $idLang),
                'link_text' => $this->blogText('M4P_BLOG_HOME_LINK_TEXT', $idLang),
                'all_url' => $this->context->link->getModuleLink($this->name, 'list'),
                'posts' => $posts,
            ],
        ]);

        return $this->fetch('module:' . $this->name . '/views/templates/hook/home.tpl');
    }

    public function hookHeader(): void
    {
        $page = $this->context->controller->php_self ?? '';
        if (in_array($page, self::CONTROLLERS, true) || ($page === 'index' && (int) Configuration::get(self::CONFIG_HOME_COUNT) > 0)) {
            $this->context->controller->registerStylesheet(
                'm4p-blog',
                'modules/' . $this->name . '/views/css/front.css',
                ['media' => 'all', 'priority' => 100],
            );
        }
    }

    public function hookActionAdminControllerSetMedia(): void
    {
        if (Tools::getValue('controller') !== self::TAB_POST) {
            return;
        }
        foreach (['css/back.css', 'js/back.js'] as $file) {
            $url = $this->_path . 'views/' . $file . '?v=' . (int) filemtime(__DIR__ . '/views/' . $file);
            strpos($file, 'css') === 0
                ? $this->context->controller->addCSS($url)
                : $this->context->controller->addJS($url);
        }
    }

    public function blogLink(?int $idLang = null): string
    {
        return $this->context->link->getModuleLink($this->name, 'list', [], null, $idLang);
    }

    public function postLink(string $rewrite, ?int $idLang = null): string
    {
        return $this->context->link->getModuleLink($this->name, 'post', ['rewrite' => $rewrite], null, $idLang);
    }

    public function categoryLink(string $rewrite, ?int $idLang = null): string
    {
        return $this->context->link->getModuleLink($this->name, 'category', ['rewrite' => $rewrite], null, $idLang);
    }

    public function authorLink(string $rewrite, ?int $idLang = null): string
    {
        return $this->context->link->getModuleLink($this->name, 'author', ['rewrite' => $rewrite], null, $idLang);
    }

    /**
     * The content blocks of a post as markup, in the order they were saved.
     */
    public function renderContent(?string $json): string
    {
        $out = '';
        foreach (M4pBlogContent::views($this, $json) as $view) {
            $this->context->smarty->assign([
                'm4pBlogSettings' => $view['settings'],
                'm4pBlogData' => $view['data'],
            ]);
            $out .= $this->fetch($view['block']->template());
        }

        return $out;
    }

    /**
     * Products chosen for a post, presented like a product listing, in the chosen order; products that
     * are disabled or hidden from the catalogue are left out.
     *
     * @param int[] $ids
     *
     * @return array<int, mixed>
     */
    public function presentProducts(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $visible = array_map('intval', array_column(Db::getInstance()->executeS(
            'SELECT `id_product` FROM `' . _DB_PREFIX_ . 'product_shop`
             WHERE `id_shop` = ' . (int) $this->context->shop->id . ' AND `active` = 1
                AND `visibility` IN ("both", "catalog") AND `id_product` IN (' . implode(',', array_map('intval', $ids)) . ')',
        ) ?: [], 'id_product'));
        $raw = array_map(
            static fn (int $id): array => ['id_product' => $id],
            array_values(array_intersect($ids, $visible)),
        );
        if ($raw === []) {
            return [];
        }

        $link = $this->context->link;
        $assembler = new ProductAssembler($this->context);
        $factory = new ProductPresenterFactory($this->context);
        $settings = $factory->getPresentationSettings();
        $presenter = new PrestaShop\PrestaShop\Adapter\Presenter\Product\ProductListingPresenter(
            new PrestaShop\PrestaShop\Adapter\Image\ImageRetriever($link),
            $link,
            new PrestaShop\PrestaShop\Adapter\Product\PriceFormatter(),
            new PrestaShop\PrestaShop\Adapter\Product\ProductColorsRetriever(),
            $this->context->getTranslator(),
        );
        $assembled = method_exists($assembler, 'assembleProducts')
            ? $assembler->assembleProducts($raw)
            : array_map([$assembler, 'assembleProduct'], $raw);

        $products = [];
        foreach ($assembled as $product) {
            $products[] = $presenter->present($settings, $product, $this->context->language);
        }

        return $products;
    }

    /**
     * Up to three latest posts of the main category of a post, without the post itself.
     *
     * @param array<string, mixed> $post
     *
     * @return array<int, array<string, mixed>>
     */
    public function relatedPosts(array $post, int $idLang): array
    {
        $idCategory = (int) ($post['id_category_default'] ?? 0);
        $limit = Configuration::hasKey(self::CONFIG_RELATED_COUNT) ? (int) Configuration::get(self::CONFIG_RELATED_COUNT) : 3;
        if ($idCategory < 1 || $limit < 1) {
            return [];
        }

        return array_map(
            fn (array $row): array => $this->presentPost($row, $idLang),
            M4pBlogPost::getPosts((int) $this->context->shop->id, $idLang, [
                'category' => $idCategory,
                'exclude' => (int) $post['id_m4p_blog_post'],
                'limit' => $limit,
            ]),
        );
    }

    /**
     * A post row as the listing and the post page templates read it.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public function presentPost(array $row, int $idLang): array
    {
        $idShop = (int) $this->context->shop->id;
        $author = $row['id_author'] ? M4pBlogAuthor::getById((int) $row['id_author'], $idShop) : null;
        $category = $row['id_category_default']
            ? M4pBlogCategory::getById((int) $row['id_category_default'], $idShop, $idLang)
            : null;
        $excerpt = trim(M4pBlogHtml::toText((string) ($row['excerpt'] ?? '')));
        if ($excerpt === '') {
            $excerpt = self::shorten(M4pBlogContent::toText($row['content'] ?? null), 200);
        }

        return [
            'id' => (int) $row['id_m4p_blog_post'],
            'title' => (string) $row['title'],
            'excerpt' => $excerpt,
            'url' => $this->postLink((string) $row['link_rewrite'], $idLang),
            'image' => $row['image'] ? M4pBlogImage::sources((string) $row['image']) : null,
            'date_published' => (string) $row['date_published'],
            'date' => Tools::displayDate((string) $row['date_published']),
            'reading_time' => (int) $row['reading_time'],
            'author' => $author ? $this->presentAuthor($author) : null,
            'category' => $category ? [
                'name' => (string) $category['name'],
                'url' => $this->categoryLink((string) $category['link_rewrite'], $idLang),
            ] : null,
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public function presentAuthor(array $row): array
    {
        return [
            'id' => (int) $row['id_m4p_blog_author'],
            'display_name' => (string) $row['display_name'],
            'initials' => self::initials((string) $row['display_name']),
            'role' => (string) $row['role'],
            'bio' => (string) $row['bio'],
            'image' => $row['image'] ? M4pBlogImage::sources((string) $row['image']) : null,
            'url' => $this->authorLink((string) $row['link_rewrite']),
            'links' => M4pBlogAuthor::decodeLinks($row['links'] ?? null),
        ];
    }

    /**
     * Categories of the blog menu, with the number of published posts in each.
     *
     * @return array<int, array<string, mixed>>
     */
    public function presentCategories(int $idLang): array
    {
        $idShop = (int) $this->context->shop->id;
        $counts = M4pBlogCategory::getPostCounts($idShop, $idLang);
        $categories = [];
        $tree = M4pBlogCategory::getTree($idShop, $idLang, true);
        foreach ($tree as $i => $row) {
            $categories[] = [
                'id' => (int) $row['id_m4p_blog_category'],
                'name' => (string) $row['name'],
                'depth' => (int) $row['depth'],
                'url' => $this->categoryLink((string) $row['link_rewrite'], $idLang),
                'total' => $counts[(int) $row['id_m4p_blog_category']] ?? 0,
                'has_children' => isset($tree[$i + 1]) && (int) $tree[$i + 1]['depth'] > (int) $row['depth'],
            ];
        }

        return $categories;
    }

    /**
     * Numbered pagination: the first and last page, the current one with its neighbours, gaps as spacers.
     *
     * @return array{pages: int, current: int, previous: ?string, next: ?string, links: list<array{page: ?int, url: ?string, current: bool}>}
     */
    public function pagination(int $total, int $current, string $baseUrl): array
    {
        $pages = (int) ceil($total / $this->postsPerPage());
        $pageUrl = static function (int $page) use ($baseUrl): string {
            $separator = strpos($baseUrl, '?') === false ? '?' : '&';

            return $page > 1 ? $baseUrl . $separator . 'page=' . $page : $baseUrl;
        };

        $links = [];
        $previousPage = 0;
        for ($page = 1; $page <= $pages; ++$page) {
            if ($page !== 1 && $page !== $pages && abs($page - $current) > 1) {
                continue;
            }
            if ($page - $previousPage > 1) {
                $links[] = ['page' => null, 'url' => null, 'current' => false];
            }
            $links[] = ['page' => $page, 'url' => $pageUrl($page), 'current' => $page === $current];
            $previousPage = $page;
        }

        return [
            'pages' => $pages,
            'current' => $current,
            'previous' => $current > 1 ? $pageUrl($current - 1) : null,
            'next' => $current < $pages ? $pageUrl($current + 1) : null,
            'links' => $links,
        ];
    }

    /**
     * First letters of the first two words of a name, for an avatar without a photo.
     */
    private static function initials(string $name): string
    {
        $initials = '';
        foreach (array_slice(preg_split('/\s+/u', trim($name)) ?: [], 0, 2) as $word) {
            $initials .= mb_strtoupper(mb_substr($word, 0, 1));
        }

        return $initials;
    }

    private static function shorten(string $text, int $length): string
    {
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        $cut = mb_substr($text, 0, $length);
        $space = mb_strrpos($cut, ' ');

        return ($space !== false ? mb_substr($cut, 0, $space) : $cut) . '…';
    }

    /**
     * Configuration keys stored per language.
     *
     * @return list<string>
     */
    private static function textKeys(): array
    {
        return array_merge([self::CONFIG_INTRO], self::CONFIG_HOME_TEXTS, M4pBlogTexts::keys());
    }

    private function adminPage(array $alerts): array
    {
        $languages = [];
        foreach (Language::getLanguages(false) as $language) {
            $languages[] = ['id' => (int) $language['id_lang'], 'iso' => (string) $language['iso_code'], 'name' => (string) $language['name']];
        }
        $enabled = Module::isEnabled($this->name);
        $repository = 'https://github.com/modules4presta/' . $this->name;

        return [
            'id' => self::PAGE_ID,
            'action' => $this->adminUrl(),
            'submit_name' => self::SUBMIT,
            'lang_id' => (int) $this->context->language->id,
            'languages' => $languages,
            'header' => [
                'logo' => $this->_path . 'views/img/brand/m4p-free.svg',
                'mark' => 'BL',
                'name' => $this->displayName,
                'purpose' => $this->trans('The blog pages of the shop and the latest posts on the home page.', [], 'Modules.M4pblog.Admin'),
                'version' => $this->version,
                'enabled' => $enabled,
                'status' => $enabled ? $this->trans('Enabled', [], 'Modules.M4pblog.Admin') : $this->trans('Disabled', [], 'Modules.M4pblog.Admin'),
                'update' => $this->updateState(),
                'links' => [
                    ['label' => $this->trans('Documentation', [], 'Modules.M4pblog.Admin'), 'url' => $repository . '#readme'],
                    ['label' => $this->trans('Changes', [], 'Modules.M4pblog.Admin'), 'url' => $repository . '/blob/main/CHANGELOG.md'],
                    ['label' => $this->trans('Help', [], 'Modules.M4pblog.Admin'), 'url' => $repository . '/issues'],
                ],
            ],
            'tiles' => $this->stateTiles(),
            'alerts' => $alerts,
            'tabs' => [
                ['id' => 'blog', 'label' => $this->trans('Blog page', [], 'Modules.M4pblog.Admin'), 'cards' => $this->blogCards()],
                ['id' => 'home', 'label' => $this->trans('Home page', [], 'Modules.M4pblog.Admin'), 'cards' => $this->homeCards()],
                ['id' => 'post', 'label' => $this->trans('Post page', [], 'Modules.M4pblog.Admin'), 'cards' => $this->postCards()],
            ],
            'i18n' => [
                'state' => $this->trans('Module state', [], 'Modules.M4pblog.Admin'),
                'tasks' => $this->trans('Settings', [], 'Modules.M4pblog.Admin'),
                'changed' => $this->trans('Changed fields: %count%', [], 'Modules.M4pblog.Admin'),
                'saving' => $this->trans('Saving…', [], 'Modules.M4pblog.Admin'),
                'discard' => $this->trans('Discard changes', [], 'Modules.M4pblog.Admin'),
                'save' => $this->trans('Save changes', [], 'Modules.M4pblog.Admin'),
                'select_all' => $this->trans('Select all', [], 'Modules.M4pblog.Admin'),
                'selected' => $this->trans('Selected %checked% of %total%', [], 'Modules.M4pblog.Admin'),
                'field_language' => $this->trans('Field language', [], 'Modules.M4pblog.Admin'),
                'filled' => $this->trans('Filled in', [], 'Modules.M4pblog.Admin'),
                'empty' => $this->trans('Empty', [], 'Modules.M4pblog.Admin'),
                'empty_languages' => $this->trans('Empty languages: %count%', [], 'Modules.M4pblog.Admin'),
                'on' => $this->trans('Yes', [], 'Modules.M4pblog.Admin'),
                'off' => $this->trans('No', [], 'Modules.M4pblog.Admin'),
            ],
        ];
    }

    /** @return array<int, string> */
    private function langTexts(string $key): array
    {
        $values = [];
        foreach (Language::getIDs(false) as $idLang) {
            $values[(int) $idLang] = $this->blogText($key, (int) $idLang);
        }

        return $values;
    }

    /** @return array<int, array<string, mixed>> */
    private function blogCards(): array
    {
        return [
            [
                'title' => $this->trans('Blog on the site', [], 'Modules.M4pblog.Admin'),
                'fields' => [
                    [
                        'type' => 'switch', 'name' => self::CONFIG_ACTIVE, 'value' => (int) $this->isBlogActive(),
                        'label' => $this->trans('Blog visible', [], 'Modules.M4pblog.Admin'),
                        'help' => $this->trans('Off: the blog pages answer 404 and the posts stay in the back office.', [], 'Modules.M4pblog.Admin'),
                    ],
                    [
                        'type' => 'number', 'name' => self::CONFIG_PER_PAGE, 'value' => $this->postsPerPage(), 'min' => 1, 'max' => 100,
                        'label' => $this->trans('Posts per page', [], 'Modules.M4pblog.Admin'),
                    ],
                ],
            ],
            [
                'title' => $this->trans('Texts of the blog page', [], 'Modules.M4pblog.Admin'),
                'fields' => [
                    [
                        'type' => 'ml_text', 'name' => 'M4P_BLOG_TITLE', 'value' => $this->langTexts('M4P_BLOG_TITLE'),
                        'label' => $this->trans('Title', [], 'Modules.M4pblog.Admin'),
                        'help' => $this->trans('The heading of the blog page, the name in the breadcrumbs and the title in search results.', [], 'Modules.M4pblog.Admin'),
                    ],
                    [
                        'type' => 'ml_textarea', 'name' => self::CONFIG_INTRO, 'value' => $this->langTexts(self::CONFIG_INTRO), 'rows' => 3,
                        'label' => $this->trans('Introduction', [], 'Modules.M4pblog.Admin'),
                        'help' => $this->trans('Under the title of the blog page. Empty: no introduction.', [], 'Modules.M4pblog.Admin'),
                    ],
                    [
                        'type' => 'ml_textarea', 'name' => 'M4P_BLOG_META_DESCRIPTION', 'value' => $this->langTexts('M4P_BLOG_META_DESCRIPTION'), 'rows' => 2,
                        'label' => $this->trans('Description in search results', [], 'Modules.M4pblog.Admin'),
                        'help' => $this->trans('Up to about 160 characters.', [], 'Modules.M4pblog.Admin'),
                    ],
                ],
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function homeCards(): array
    {
        $categories = [['value' => '0', 'label' => $this->trans('All posts', [], 'Modules.M4pblog.Admin')]];
        foreach (M4pBlogCategory::getTree((int) $this->context->shop->id, (int) $this->context->language->id) as $category) {
            $categories[] = [
                'value' => (string) (int) $category['id_m4p_blog_category'],
                'label' => str_repeat('– ', max(0, (int) $category['depth'])) . $category['name'],
            ];
        }

        return [
            [
                'title' => $this->trans('Posts on the home page', [], 'Modules.M4pblog.Admin'),
                'fields' => [
                    [
                        'type' => 'number', 'name' => self::CONFIG_HOME_COUNT, 'value' => (int) Configuration::get(self::CONFIG_HOME_COUNT), 'min' => 0, 'max' => 12,
                        'label' => $this->trans('Number of posts', [], 'Modules.M4pblog.Admin'),
                        'help' => $this->trans('The latest published posts. 0 hides the block on the home page.', [], 'Modules.M4pblog.Admin'),
                    ],
                    [
                        'type' => 'select', 'name' => self::CONFIG_HOME_CATEGORY, 'value' => (string) (int) Configuration::get(self::CONFIG_HOME_CATEGORY), 'options' => $categories,
                        'label' => $this->trans('Posts from', [], 'Modules.M4pblog.Admin'),
                    ],
                ],
            ],
            [
                'title' => $this->trans('Heading and panel', [], 'Modules.M4pblog.Admin'),
                'desc' => $this->trans('The panel stands beside the posts with a title, a text and a link to the blog.', [], 'Modules.M4pblog.Admin'),
                'fields' => [
                    [
                        'type' => 'ml_text', 'name' => 'M4P_BLOG_HOME_TITLE', 'value' => $this->langTexts('M4P_BLOG_HOME_TITLE'),
                        'label' => $this->trans('Section title', [], 'Modules.M4pblog.Admin'),
                        'help' => $this->trans('Empty: the section has no title.', [], 'Modules.M4pblog.Admin'),
                    ],
                    [
                        'type' => 'ml_text', 'name' => 'M4P_BLOG_HOME_INTRO_TITLE', 'value' => $this->langTexts('M4P_BLOG_HOME_INTRO_TITLE'),
                        'label' => $this->trans('Panel title', [], 'Modules.M4pblog.Admin'),
                        'help' => $this->trans('Empty: no panel, the posts take the whole width.', [], 'Modules.M4pblog.Admin'),
                    ],
                    [
                        'type' => 'ml_textarea', 'name' => 'M4P_BLOG_HOME_INTRO', 'value' => $this->langTexts('M4P_BLOG_HOME_INTRO'), 'rows' => 3,
                        'label' => $this->trans('Panel text', [], 'Modules.M4pblog.Admin'),
                    ],
                    [
                        'type' => 'ml_text', 'name' => 'M4P_BLOG_HOME_LINK_TEXT', 'value' => $this->langTexts('M4P_BLOG_HOME_LINK_TEXT'),
                        'label' => $this->trans('Text of the link to the blog', [], 'Modules.M4pblog.Admin'),
                        'help' => $this->trans('Empty: no link.', [], 'Modules.M4pblog.Admin'),
                    ],
                ],
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function postCards(): array
    {
        return [
            [
                'title' => $this->trans('Products from the post', [], 'Modules.M4pblog.Admin'),
                'desc' => $this->trans('The products chosen in the post, under its content.', [], 'Modules.M4pblog.Admin'),
                'fields' => [
                    [
                        'type' => 'ml_text', 'name' => 'M4P_BLOG_PRODUCTS_TITLE', 'value' => $this->langTexts('M4P_BLOG_PRODUCTS_TITLE'),
                        'label' => $this->trans('Title', [], 'Modules.M4pblog.Admin'),
                        'help' => $this->trans('Used when the post has no title of its own for the products.', [], 'Modules.M4pblog.Admin'),
                    ],
                    [
                        'type' => 'ml_text', 'name' => 'M4P_BLOG_PRODUCTS_LINK_TEXT', 'value' => $this->langTexts('M4P_BLOG_PRODUCTS_LINK_TEXT'),
                        'label' => $this->trans('Text of the link to the catalogue', [], 'Modules.M4pblog.Admin'),
                        'help' => $this->trans('The link leads to the home category of the shop. Empty: no link.', [], 'Modules.M4pblog.Admin'),
                    ],
                ],
            ],
            [
                'title' => $this->trans('More from the blog', [], 'Modules.M4pblog.Admin'),
                'desc' => $this->trans('Other posts of the same category at the end of the post.', [], 'Modules.M4pblog.Admin'),
                'fields' => [
                    [
                        'type' => 'number', 'name' => self::CONFIG_RELATED_COUNT, 'min' => 0, 'max' => 6,
                        'value' => Configuration::hasKey(self::CONFIG_RELATED_COUNT) ? (int) Configuration::get(self::CONFIG_RELATED_COUNT) : 3,
                        'label' => $this->trans('Number of posts', [], 'Modules.M4pblog.Admin'),
                        'help' => $this->trans('0 hides the section.', [], 'Modules.M4pblog.Admin'),
                    ],
                    [
                        'type' => 'ml_text', 'name' => 'M4P_BLOG_RELATED_TITLE', 'value' => $this->langTexts('M4P_BLOG_RELATED_TITLE'),
                        'label' => $this->trans('Title', [], 'Modules.M4pblog.Admin'),
                    ],
                ],
            ],
        ];
    }

    /**
     * Update line of the header from m4p_core's update check; null hides it when m4p_core is not there.
     *
     * @return array{type: string, label: string, url: string}|null
     */
    private function updateState(): ?array
    {
        if (!Module::isEnabled(self::CORE_MODULE)) {
            return null;
        }
        Module::getInstanceByName(self::CORE_MODULE);
        if (!class_exists('M4pCoreUpdates')) {
            return null;
        }
        foreach (M4pCoreUpdates::components() as $row) {
            if ($row['theme'] || $row['name'] !== $this->name) {
                continue;
            }
            if ($row['state'] === M4pCoreUpdates::STATE_UPDATE) {
                return ['type' => 'info', 'label' => $this->trans('Version %version% available', ['%version%' => $row['available']], 'Modules.M4pblog.Admin'), 'url' => (string) $row['url']];
            }
            if ($row['state'] === M4pCoreUpdates::STATE_CURRENT) {
                return ['type' => 'success', 'label' => $this->trans('Up to date', [], 'Modules.M4pblog.Admin'), 'url' => ''];
            }
        }

        return ['type' => 'neutral', 'label' => $this->trans('Updates: not checked', [], 'Modules.M4pblog.Admin'), 'url' => ''];
    }

    /** @return array<int, array<string, mixed>> */
    private function stateTiles(): array
    {
        $idShop = (int) $this->context->shop->id;
        $idLang = (int) $this->context->language->id;
        $active = $this->isBlogActive();
        $published = M4pBlogPost::countPosts($idShop, $idLang);
        $homeCount = (int) Configuration::get(self::CONFIG_HOME_COUNT);
        $idCategory = (int) Configuration::get(self::CONFIG_HOME_CATEGORY);
        $category = $idCategory ? M4pBlogCategory::getById($idCategory, $idShop, $idLang) : null;
        $info = $this->trans('Information', [], 'Modules.M4pblog.Admin');
        $homeShown = $active && $homeCount > 0;

        return [
            [
                'label' => $this->trans('Blog', [], 'Modules.M4pblog.Admin'),
                'value' => $active ? $this->trans('Visible', [], 'Modules.M4pblog.Admin') : $this->trans('Turned off', [], 'Modules.M4pblog.Admin'),
                'note' => $active ? '' : $this->trans('The blog pages answer 404', [], 'Modules.M4pblog.Admin'),
                'url' => $active ? $this->blogLink() : '',
                'state' => $active ? 'ok' : 'warning',
                'state_label' => $active ? $this->trans('Fine', [], 'Modules.M4pblog.Admin') : $this->trans('The blog is not shown', [], 'Modules.M4pblog.Admin'),
            ],
            [
                'label' => $this->trans('Published posts', [], 'Modules.M4pblog.Admin'),
                'value' => $published,
                'note' => $this->trans('Manage posts', [], 'Modules.M4pblog.Admin'),
                'url' => $this->context->link->getAdminLink(self::TAB_POST),
                'state' => $published ? 'ok' : 'warning',
                'state_label' => $published ? $info : $this->trans('No published post', [], 'Modules.M4pblog.Admin'),
            ],
            [
                'label' => $this->trans('Posts on the home page', [], 'Modules.M4pblog.Admin'),
                'value' => $homeShown ? $homeCount : $this->trans('Block hidden', [], 'Modules.M4pblog.Admin'),
                'note' => $homeShown && is_array($category) ? $this->trans('Category: %name%', ['%name%' => $category['name']], 'Modules.M4pblog.Admin') : '',
                'state' => $homeShown ? 'ok' : 'empty',
                'state_label' => $info,
            ],
        ];
    }

    private function runSql(string $step): bool
    {
        $file = __DIR__ . '/sql/' . $step . '.php';
        if (!file_exists($file)) {
            return true;
        }
        foreach ((array) (include $file) as $query) {
            if (!Db::getInstance()->execute($query)) {
                return false;
            }
        }

        return true;
    }

    private function installHooks(): bool
    {
        $hooks = [
            self::HOOK_JSONLD => [
                'Blog structured data',
                'Structured data of a blog page; m4p_blog renders none itself (m4p_blog).',
            ],
            self::HOOK_POST_AFTER_CONTENT => [
                'After the blog post content',
                'Below the content of a post, above the author box (m4p_blog).',
            ],
        ];

        foreach ($hooks as $name => [$title, $description]) {
            if (Hook::getIdByName($name)) {
                continue;
            }
            $hook = new Hook();
            $hook->name = $name;
            $hook->title = $title;
            $hook->description = $description;
            if (!$hook->add()) {
                return false;
            }
        }

        return true;
    }

    private function installTabs(): bool
    {
        $tabs = [
            self::TAB_PARENT => [$this->trans('Blog', [], 'Modules.M4pblog.Admin'), 0, 'rss_feed'],
            self::TAB_POST => [$this->trans('Posts', [], 'Modules.M4pblog.Admin'), self::TAB_PARENT, 'description'],
            self::TAB_CATEGORY => [$this->trans('Categories', [], 'Admin.Global'), self::TAB_PARENT, 'folder'],
            self::TAB_AUTHOR => [$this->trans('Authors', [], 'Modules.M4pblog.Admin'), self::TAB_PARENT, 'person'],
        ];

        foreach ($tabs as $className => [$name, $parent, $icon]) {
            if (Tab::getIdFromClassName($className)) {
                continue;
            }

            $tab = new Tab();
            $tab->class_name = $className;
            $tab->module = $this->name;
            $tab->id_parent = $parent === 0 ? 0 : (int) Tab::getIdFromClassName($parent);
            $tab->active = 1;
            $tab->icon = $icon;
            foreach (Language::getLanguages(false) as $language) {
                $tab->name[(int) $language['id_lang']] = $name;
            }

            if (!$tab->add()) {
                return false;
            }
        }

        return true;
    }

    private function uninstallTabs(): bool
    {
        foreach ([self::TAB_POST, self::TAB_CATEGORY, self::TAB_AUTHOR, self::TAB_PARENT] as $className) {
            $idTab = (int) Tab::getIdFromClassName($className);
            if ($idTab) {
                (new Tab($idTab))->delete();
            }
        }

        return true;
    }
}
