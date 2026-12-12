<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 * 	DO NOT MODIFY THIS FILE DIRECTLY AS IT WILL BE OVERWRITTEN IN THE NEXT UPDATE
 *  You can easily override all files under /frontend/ folder.
 *	Just copy the file to ROOT/templates/YOURTEMPLATE/html/frontend/blog/ folder to create and override
 */

use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Language\Text;
// No direct access.
defined('_JEXEC') or die;
extract($displayData);

$params = $article->params;
$items = $params->get('astroid_article_gallery_items', []);
if (empty($items)) {
   return;
}
$mainframe = Factory::getApplication();
$wa = $mainframe->getDocument()->getWebAssetManager();
$wa->useScript('bootstrap.carousel');
$index = 0;
$active = true;
$width = $params->get('astroid_article_gallery_width', '');
$width = !empty($width) && preg_match('/^[a-z0-9.,%()+*\/\s-]+$/i', $width) ? 'max-width:' . $width : '';
$hasItems = false;
?>
<div style="<?php echo htmlspecialchars($width, ENT_QUOTES, 'UTF-8'); ?>" id="article-gallery" class="article-gallery carousel slide" data-bs-ride="carousel">
   <?php if (!empty($params->get('astroid_article_gallery_bullets', 1))) { ?>
    <div class="carousel-indicators">
    <?php foreach ($items as $item) { ?>
        <?php
        if (empty($item['image'])) {
            continue;
        }
        ?>
        <button type="button" data-bs-target="#article-gallery" data-bs-slide-to="<?php echo $index; ?>" class="<?php echo $active ? 'active' : ''; ?>"></button>
        <?php
        $index++;
        $active = false;
    }
    $active = true;
    ?>
    </div>
    <?php } ?>
    <div class="carousel-inner">
        <?php foreach ($items as $item) { ?>
            <?php
            if (empty($item['image'])) {
                continue;
            }
            $hasItems = true;
            ?>
            <div class="carousel-item<?php echo $active ? ' active' : ''; ?>">
                <?php if (!empty($item['image'])) { ?>
                    <img class="d-block w-100" src="<?php echo htmlspecialchars(Uri::root() . $item['image'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo empty($item['title']) ? '' : htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?>">
                <?php } ?>
                <?php if (!empty($item['title']) || !empty($item['description'])) { ?>
                    <div class="carousel-caption d-none d-md-block">
                        <?php if (!empty($item['title'])) { ?>
                            <h5><?php echo htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?></h5>
                        <?php } ?>
                        <?php if (!empty($item['description'])) { ?>
                            <p><?php echo htmlspecialchars($item['description'], ENT_QUOTES, 'UTF-8'); ?></p>
                        <?php } ?>
                    </div>
                <?php } ?>
            </div>
            <?php
            $active = false;
        }
        ?>
    </div>
    <?php if ($hasItems && !empty($params->get('astroid_article_gallery_navigation', 1))) { ?>
        <button class="carousel-control-prev" type="button" data-bs-target="#article-gallery" data-bs-slide="prev">
            <span class="carousel-control-prev-icon" aria-hidden="true"></span>
            <span class="visually-hidden"><?php echo Text::_('JPREVIOUS'); ?></span>
        </button>
        <button class="carousel-control-next" type="button" data-bs-target="#article-gallery" data-bs-slide="next">
            <span class="carousel-control-next-icon" aria-hidden="true"></span>
            <span class="visually-hidden"><?php echo Text::_('JNEXT'); ?></span>
        </button>
    <?php } ?>
</div>