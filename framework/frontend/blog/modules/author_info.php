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
use Joomla\CMS\Filter\InputFilter;
use Joomla\Registry\Registry;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\UserFactoryInterface;
// No direct access.
defined('_JEXEC') or die;
extract($displayData);

// Get User Details
$user = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($article->created_by);
if (empty($user) || empty($user->id)) {
    return false;
}
$params = new Registry();
$params->loadString((string) $user->params, 'JSON');
// Get social profiles
$socials = $params->get('astroid_author_social', '[]');

if (is_string($socials)) {
   $socials = \json_decode($socials, true);
} else {
   $items = [];
   foreach ($socials as $social) {
      $items['icon'][] = $social->icon ?? '';
      $items['link'][] = $social->link ?? '';
   }
   $socials = $items;
}

// The profile is written by the user: only keep icon classes and links without a script scheme, and escape everything.
$socialLinks = [];
if (is_array($socials) && isset($socials['icon']) && is_array($socials['icon'])) {
   foreach ($socials['icon'] as $key => $icon) {
      $link = trim((string) ($socials['link'][$key] ?? ''));
      $icon = trim((string) $icon);
      $scheme = [];
      if ($link === '' || !preg_match('/^[A-Za-z0-9 _-]+$/', $icon)
         || (preg_match('/^([a-z][a-z0-9+.\-]*):/i', preg_replace('/[\x00-\x20]+/', '', $link), $scheme) && !in_array(strtolower($scheme[1]), ['http', 'https', 'mailto'], true))) {
         continue;
      }
      $socialLinks[] = ['icon' => $icon, 'link' => $link];
   }
}
$aboutMe = (string) $params->get('astroid_author_aboutme', '');
if ($aboutMe !== '') {
   // Exactly what the safehtml filter of the field runs (Joomla\CMS\Form\Filter\SafehtmlFilter), for profiles saved before it was there.
   $aboutMe = InputFilter::getInstance([], [], InputFilter::ONLY_BLOCK_DEFINED_TAGS, InputFilter::ONLY_BLOCK_DEFINED_ATTRIBUTES)->clean($aboutMe, 'html');
}
$authorName = htmlspecialchars((string) $user->name, ENT_QUOTES, 'UTF-8');
$avatarAlt = htmlspecialchars($user->name . "'s Avatar", ENT_QUOTES, 'UTF-8');

$hash_email = md5(strtolower(trim($user->email)));
?>

<div class="author-wrap">
   <div class="author-body">
      <div class="author-header">
         <?php if (!empty($params->get('astroid_author_picture', 0))) { ?>
            <div class="author-thumb">
               <?php if ($params->get('astroid_author_picture', 'gravatar') == "upload") { ?>
                  <?php if (!empty($params->get('upload', ''))) { ?>
                     <img width="100" src="<?php echo htmlspecialchars(Uri::base() . $params->get('upload', ''), ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo $avatarAlt; ?>" />
                  <?php } else { ?>
                     <img width="100" src="<?php echo htmlspecialchars(Uri::base() . 'images/' . $template->template . '/user-avatar.png', ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo $avatarAlt; ?>" />
                  <?php } ?>
               <?php } ?>
               <?php if ($params->get('astroid_author_picture', '') == "gravatar") { ?>
                  <img src="https://www.gravatar.com/avatar/<?php echo $hash_email; ?>" alt="<?php echo $avatarAlt; ?>" />
               <?php } ?>
            </div>
         <?php } ?>
         <div class="author-info">
            <h3 class="author-name"><?php echo $authorName; ?></h3>
            <?php if (!empty($socialLinks)) { ?>
               <ul class="author-social-links">
                  <?php foreach ($socialLinks as $social) { ?>
                     <li class="author-social-link">
                        <a target="_blank" rel="noopener" href="<?php echo htmlspecialchars($social['link'], ENT_QUOTES, 'UTF-8'); ?>"><i class="<?php echo htmlspecialchars($social['icon'], ENT_QUOTES, 'UTF-8'); ?> fa-lg" aria-hidden="true"></i><span class="visually-hidden"><?php echo htmlspecialchars($social['icon'], ENT_QUOTES, 'UTF-8'); ?></span></a>
                     </li>
                  <?php } ?>
               </ul>
            <?php } ?>
         </div>
      </div>
      <?php if ($aboutMe !== '') { ?>
         <p class="author-description"><?php echo $aboutMe; ?></p>
      <?php } ?>
   </div>
</div>
