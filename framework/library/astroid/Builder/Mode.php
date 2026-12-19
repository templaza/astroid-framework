<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Builder;

use Astroid\Layout\Draft;
use Joomla\CMS\Factory;
use Joomla\CMS\User\UserFactoryInterface;

defined('_JEXEC') or die;

/**
 * Builder mode of the site: a request of the builder's preview frame.
 *
 * It is active only when the request carries a valid token, the user in it may still edit layouts
 * and has the layout checked out. Then the site renders the draft of that layout in place of the
 * saved one and marks the elements of the page so the builder can address them. Without all of
 * that a request is an ordinary page view and nothing here has any effect.
 */
class Mode
{
    public const PARAMETER = 'astroid_builder';

    /** Request parameter: show the sub layout that is being edited on its own. */
    public const ALONE = 'astroid_builder_alone';

    protected static bool $booted = false;

    protected static ?Target $target = null;

    protected static ?array $layout = null;

    protected static int $userId = 0;

    /** The page layout the page shows, as "type/name", once the template has chosen it. */
    protected static string $page = '';

    /**
     * Whether the request asks for builder mode at all (valid or not).
     */
    public static function requested(): bool
    {
        try {
            return (string) Factory::getApplication()->input->get->get(self::PARAMETER, '', 'RAW') !== '';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Decide once per request whether builder mode is active.
     */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        try {
            $app = Factory::getApplication();
            if (!$app->isClient('site') || !self::requested() || !Draft::available()) {
                return;
            }
            $claim = Token::verify($app->input->get->get(self::PARAMETER, '', 'RAW'));
            if ($claim === null || !self::mayEdit($claim['user'])) {
                return;
            }
            $target = $claim['target'];
            $draft  = (new Draft())->find($target->name, $target->template, $target->type);
            if (!$draft || (int) $draft->checked_out !== $claim['user']) {
                return;
            }
            $layout = \json_decode((string) $draft->data, true);
            if (!is_array($layout) || !isset($layout['sections'])) {
                return;
            }
            self::$target = $target;
            self::$layout = $layout;
            self::$userId = $claim['user'];

            // The page shows unpublished work: keep it out of caches and search engines, and keep
            // its address, which holds the token, away from the other sites the page loads from: they
            // get the name of this site only, which a YouTube player asks for.
            $app->allowCache(false);
            $app->setHeader('X-Robots-Tag', 'noindex, nofollow', true);
            $app->setHeader('Cache-Control', 'no-store', true);
            $app->setHeader('Referrer-Policy', 'strict-origin-when-cross-origin', true);
        } catch (\Throwable $e) {
            self::$target = null;
            self::$layout = null;
        }
    }

    protected static function mayEdit(int $userId): bool
    {
        $user = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($userId);

        return $user && (int) $user->id === $userId && !$user->block
            && ($user->authorise('astroid.layout.edit', 'com_astroid') || $user->authorise('core.admin', 'com_astroid'));
    }

    public static function active(): bool
    {
        self::boot();

        return self::$target !== null;
    }

    public static function target(): ?Target
    {
        self::boot();

        return self::$target;
    }

    /**
     * Whether the page shows the layout that is being edited in place of its own layout: a sub
     * layout on its own, a page layout (of a style, or a main layout) instead of the layout the
     * menu item of the page chooses. The builder asks for that when the page it shows does not
     * use the layout, so there would be nothing to look at.
     */
    public static function alone(): bool
    {
        self::boot();
        if (self::$target === null || !in_array(self::$target->type, ['layouts', 'main_layouts', Target::TYPE_STYLE], true)) {
            return false;
        }
        try {
            return Factory::getApplication()->input->get->getInt(self::ALONE, 0) === 1;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * The template tells which page layout the page shows: the layout of a style or a main layout.
     */
    public static function page(string $type, string $name): void
    {
        self::$page = $type . '/' . $name;
    }

    /**
     * Whether the layout of the page is another page layout than the one being edited. Its parts
     * are then marked as not belonging to the edited layout, so the builder does not offer them.
     */
    public static function otherPage(): bool
    {
        self::boot();
        if (self::$target === null || self::$page === '' || !in_array(self::$target->type, ['main_layouts', Target::TYPE_STYLE], true)) {
            return false;
        }

        return self::$page !== self::$target->type . '/' . self::$target->name;
    }

    /**
     * The id of the editor, or 0 when builder mode is not active.
     */
    public static function userId(): int
    {
        self::boot();

        return self::$userId;
    }

    /**
     * The draft to render in place of a saved layout, or null when that layout is not the one
     * being edited.
     */
    public static function layoutFor(string $type, string $template, string $name): ?array
    {
        self::boot();

        return self::$target !== null && self::$target->is($type, $template, $name) ? self::$layout : null;
    }

    /**
     * The page CSS of a preview is written to one file per editor and layout:
     * compiled-{this prefix}{hash}.css
     */
    public static function cssPrefix(int $userId, Target $target): string
    {
        return 'builder-' . $userId . '-' . substr(md5($target->type . '/' . $target->name), 0, 8) . '-';
    }

    /**
     * Delete the page CSS files the previews of an editor left behind, except the one to keep.
     */
    public static function clearCss(int $userId, Target $target, string $keep = ''): void
    {
        $pattern = JPATH_SITE . '/media/templates/site/' . $target->template . '/css/compiled-' . self::cssPrefix($userId, $target) . '*.css';
        foreach (glob($pattern) ?: [] as $file) {
            if ($keep === '' || basename($file) !== $keep) {
                @unlink($file);
            }
        }
    }

    /**
     * For tests: forget the decision of this request.
     */
    public static function reset(): void
    {
        self::$booted = false;
        self::$target = null;
        self::$layout = null;
        self::$userId = 0;
        self::$page   = '';
    }
}
