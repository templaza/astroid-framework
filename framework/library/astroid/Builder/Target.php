<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Builder;

use Astroid\Helper;
use Astroid\Helper\Validate;
use Astroid\Layout\Repository;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

defined('_JEXEC') or die;

/**
 * The layout a builder session edits.
 *
 * Besides the layouts of the repository (main_layouts, layouts, article_layouts) there is the
 * layout most sites actually use: the one stored inside the options of a template style, under
 * the "layout" key of params/{style id}.json. That one has the type "style" and the style id as
 * its name.
 */
class Target
{
    public const TYPE_STYLE = 'style';

    public string $type;

    public string $template;

    public string $name;

    /**
     * @throws  \Exception  when a part is not valid
     */
    public function __construct(string $type, string $template, string $name)
    {
        $this->template = Validate::template($template, true);
        if ($type === self::TYPE_STYLE) {
            if (!ctype_digit($name) || (int) $name <= 0) {
                throw new \Exception('Invalid template style', 400);
            }
            $this->type = $type;
            $this->name = (string) (int) $name;
        } else {
            $this->type = Validate::layoutType($type);
            $this->name = Validate::layoutName($name, true);
        }
    }

    /**
     * The layout a site template style shows: its own layout, or the named main layout it points at.
     *
     * @throws  \Exception  when the style does not exist
     */
    public static function ofStyle(int $styleId): self
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('template'))
            ->from($db->quoteName('#__template_styles'))
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('client_id') . ' = 0')
            ->bind(':id', $styleId, ParameterType::INTEGER);
        $template = (string) $db->setQuery($query)->loadResult();
        if ($template === '') {
            throw new \Exception('Template style not found', 404);
        }
        $target = new self(self::TYPE_STYLE, $template, (string) $styleId);
        $named  = $target->namedMainLayout();

        return $named !== '' ? new self('main_layouts', $template, $named) : $target;
    }

    public function is(string $type, string $template, string $name): bool
    {
        return $this->type === $type && $this->template === $template && $this->name === $name;
    }

    protected function styleFile(): string
    {
        return JPATH_SITE . '/media/templates/site/' . $this->template . '/params/' . $this->name . '.json';
    }

    /**
     * The saved layout data (devices and sections) of the target.
     *
     * @throws  \Exception  when the target does not exist or cannot be edited as a layout
     */
    public function read(): array
    {
        if ($this->type === self::TYPE_STYLE) {
            $params = $this->readStyle();
            $layout = $params['layout'] ?? null;
            if ($layout === null || $layout === '') {
                $layout = \json_decode((string) file_get_contents(ASTROID_MEDIA . '/json/layouts/default.json'), true);
            } elseif (is_string($layout)) {
                if (!Helper::isJsonString($layout)) {
                    // The style points at a named main layout: that layout is the thing to edit.
                    throw new \Exception('This style uses the main layout "' . $layout . '"', 409);
                }
                $layout = \json_decode($layout, true);
            }
        } else {
            $found  = Repository::get()->find($this->name, $this->template, $this->type);
            $layout = $found['data'] ?? null;
            if (is_string($layout)) {
                $layout = \json_decode($layout, true);
            }
        }
        if (!is_array($layout) || !isset($layout['sections'])) {
            throw new \Exception('Layout not found', 404);
        }

        return $layout;
    }

    /**
     * Write layout data to the target. Everything else about it (title, thumbnail, the other
     * options of the style) is kept.
     */
    public function write(array $layout): void
    {
        if (empty($layout['sections']) || !is_array($layout['sections'])) {
            throw new \Exception('Invalid layout data. Sections is empty', 400);
        }
        if ($this->type === self::TYPE_STYLE) {
            $params           = $this->readStyle();
            $params['layout'] = \json_encode($layout);
            Helper::putContents($this->styleFile(), \json_encode($params));
            Helper::refreshVersion();

            return;
        }
        $repository = Repository::get();
        $found      = $repository->find($this->name, $this->template, $this->type);
        if (!$found) {
            throw new \Exception('Layout not found', 404);
        }
        $repository->save($this->name, $this->template, $this->type, [
            'title'     => $found['title'] ?? $this->name,
            'desc'      => $found['desc'] ?? '',
            'thumbnail' => basename(str_replace('\\', '/', (string) ($found['thumbnail'] ?? ''))),
            'data'      => $layout,
            'name'      => $this->name,
        ]);
    }

    /**
     * The name of the main layout a style points at, or '' when the style holds its own layout.
     */
    public function namedMainLayout(): string
    {
        if ($this->type !== self::TYPE_STYLE) {
            return '';
        }
        try {
            $layout = $this->readStyle()['layout'] ?? '';
        } catch (\Exception $e) {
            return '';
        }

        return is_string($layout) && $layout !== '' && !Helper::isJsonString($layout) ? $layout : '';
    }

    protected function readStyle(): array
    {
        $file = $this->styleFile();
        if (!is_file($file)) {
            // A style that was never opened has no options file yet: create it the way the site does.
            Helper\Template::setTemplateDefaults($this->template, (int) $this->name);
        }
        if (!is_file($file)) {
            throw new \Exception('This is not a style of an Astroid template', 404);
        }
        $json = trim((string) file_get_contents($file));
        if ($json === '') {
            return [];
        }
        $params = \json_decode($json, true);
        if (!is_array($params)) {
            throw new \Exception('The options of this template style cannot be read', 500);
        }

        return $params;
    }

    public static function hash(array $layout): string
    {
        return md5((string) \json_encode($layout));
    }
}
