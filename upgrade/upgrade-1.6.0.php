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

require_once dirname(__DIR__) . '/classes/M4pBlogTexts.php';

/**
 * The blog title, the description in search results and the headings and links of the home page block and of the
 * post page become settings per language, starting from the texts shown so far; the post page keeps three posts
 * of the same category.
 */
function upgrade_module_1_6_0($module): bool
{
    if (!Configuration::hasKey('M4P_BLOG_RELATED_COUNT') && !Configuration::updateValue('M4P_BLOG_RELATED_COUNT', 3)) {
        return false;
    }

    return M4pBlogTexts::run();
}
