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
 * The role and the bio of an author get one value per language: every language starts with the stored text.
 */
function upgrade_module_1_4_0(M4p_Blog $module): bool
{
    $db = Db::getInstance();
    $prefix = _DB_PREFIX_;
    if (
        !$db->execute("CREATE TABLE IF NOT EXISTS `{$prefix}m4p_blog_author_lang` (
        `id_m4p_blog_author` INT UNSIGNED NOT NULL,
        `id_lang` INT UNSIGNED NOT NULL,
        `role` VARCHAR(255) NOT NULL DEFAULT '',
        `bio` TEXT,
        PRIMARY KEY (`id_m4p_blog_author`, `id_lang`)
    ) ENGINE=" . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;')
    ) {
        return false;
    }

    if (!$db->executeS("SHOW COLUMNS FROM `{$prefix}m4p_blog_author` LIKE 'bio'")) {
        return true;
    }

    foreach (Language::getIDs(false) as $idLang) {
        $copied = $db->execute("INSERT IGNORE INTO `{$prefix}m4p_blog_author_lang` (`id_m4p_blog_author`, `id_lang`, `role`, `bio`)
            SELECT `id_m4p_blog_author`, " . (int) $idLang . ", `role`, `bio` FROM `{$prefix}m4p_blog_author`");
        if (!$copied) {
            return false;
        }
    }

    return $db->execute("ALTER TABLE `{$prefix}m4p_blog_author` DROP COLUMN `role`, DROP COLUMN `bio`");
}
