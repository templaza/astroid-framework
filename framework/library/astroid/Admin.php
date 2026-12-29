<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid;
use Astroid\Element\Layout;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Astroid\Helper\Validate;
use Astroid\Layout\Draft;
use Astroid\Layout\Repository;
use Joomla\Filesystem\Folder;
use Joomla\Filesystem\File;
use Joomla\CMS\Uri\Uri;
use Astroid\Component\Includer;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Filter\OutputFilter;
use Astroid\Component\Utility;
use Joomla\Filesystem\Path;

defined('_JEXEC') or die;

class Admin extends Helper\Client
{
    public function onAfterRender(): void
    {
        // Only run template-admin specific logic when we are inside com_templates (styles view)
        if ($this->isAdminTemplates()) {
            $this->checkAdminAuth();
            $this->addTemplateLabels();
        }
    }

    public function onBeforeRender(): void
    {
        // Only run template-admin specific logic when we are inside com_templates (styles view)
        if ($this->isAdminTemplates()) {
            $this->checkAdminAuth();
            Utility::showFreeTemplate();
        }
    }

    protected function save(): void
    {
        // Get the application input object
        $app = Factory::getApplication();
        $input = $app->input;

        $this->checkAuth();
        $this->checkAdminAuth();
        $params = $input->post->get('params', '', 'RAW');
        $template = Framework::getTemplate();

        $astroid_preset = $input->post->get('astroid-preset', 0, 'INT');
        if ($astroid_preset) {
            $params = \json_decode($params, true);
            $preset = [
                'title' => $app->input->post->get('astroid-preset-name', '', 'RAW'),
                'desc' => $app->input->post->get('astroid-preset-desc', '', 'RAW'),
                'thumbnail' => '',
                'preset' => $params
            ];
            $preset_name = uniqid(OutputFilter::stringURLSafe($preset['title']).'-');

            Helper::putContents(JPATH_SITE . "/media/templates/site/{$template->template}/astroid/presets/" . $preset_name . '.json', \json_encode($preset));

            // Save Main Layout Preset
            Layout::saveLayoutPreset('main_layouts', $template->template);

            // Save Sub-Layout Preset
            Layout::saveLayoutPreset('layouts', $template->template);

            // Save Article-Layout Preset
            Layout::saveLayoutPreset('article_layouts', $template->template);

            $this->response($preset_name);
        } else {
            try {
                // The layout of the style is part of these options: do not save over somebody's builder session.
                Draft::assertEditable((string) $template->id, (string) $template->template, Builder\Target::TYPE_STYLE);
            } catch (\Exception $e) {
                $this->errorResponse($e);
            }
            Helper::putContents(JPATH_SITE . "/media/templates/site/{$template->template}/params" . '/' . $template->id . '.json', $params);
            Helper::refreshVersion();
            $saved = \json_decode((string) $params, true);
            $saved = is_array($saved) && is_string($saved['layout'] ?? null) ? \json_decode($saved['layout'], true) : null;
            if (is_array($saved) && isset($saved['sections'])) {
                // The editor keeps the layout checked out: their working copy follows what was saved.
                Draft::rebase((string) $template->id, (string) $template->template, Builder\Target::TYPE_STYLE, $saved);
            }
            $warning = is_array($saved) ? Helper\CustomCss::warning($saved) : '';
            $this->response($warning !== '' ? ['warning' => $warning] : 'saved');
        }
    }

    protected function media(): void
    {
        $this->checkAuth();
        $this->checkAdminAuth();
        $action = Factory::getApplication()->input->get('action', '', 'RAW');
        $func = Helper::classify($action);
        if (!in_array(strtolower($func), ['library', 'upload', 'createfolder', 'remove', 'rename'], true) || !method_exists(Helper\Media::class, $func)) {
            throw new \Exception("`{$func}` function not found in Astroid\\Helper\\Media");
        }
        $this->response(Helper\Media::$func());
    }

    protected function getLayouts(): void
    {
        $this->checkAdminAuth();
        $app = Factory::getApplication();
        $template_name  = Validate::template($app->input->get('template', NULL, 'RAW'));
        $type           = Validate::layoutType($app->input->get('type', 'layouts', 'RAW'));
        $this->response(Layout::getDatalayouts($template_name, $type));
    }

    protected function getLayoutsById(): void
    {
        $this->checkAdminAuth();
        $app = Factory::getApplication();
        $id  = $app->input->getInt('id', 0);
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db
            ->getQuery(true)
            ->select('s.template')
            ->from('#__template_styles as s');
        if ($id > 0) {
            $query->where('s.id = :id')
                ->bind(':id', $id, ParameterType::INTEGER);
        } else {
            // "Use Default" in a menu item: the layouts of the default style of the site.
            $query->where('s.client_id = 0')
                ->where('s.home = ' . $db->quote('1'));
        }
        $db->setQuery($query);
        $template_name = Validate::template($db->loadResult());
        $type          = Validate::layoutType($app->input->get('type', 'layouts', 'RAW'));
        $this->response(Layout::getDatalayouts($template_name, $type));
    }

    protected function getLayout(): true
    {
        try {
            // Check for request forgeries.
            $this->checkAuth();
            $this->checkAdminAuth();
            $app            = Factory::getApplication();
            $template_name  = Validate::template($app->input->get('template', NULL, 'RAW'));
            $filename       = Validate::layoutName($app->input->get('name', NULL, 'RAW'));
            $type           = Validate::layoutType($app->input->get('type', 'layouts', 'RAW'));
            $layout         = Layout::getDataLayout($filename, $template_name, $type);
            if (!is_string($layout['data'])) {
                $layout['data'] = \json_encode($layout['data']);
            }
            $this->response($layout);
        } catch (\Exception $e) {
            $this->errorResponse($e);
        }
        return true;
    }

    protected function saveLayout(): true
    {
        try {
            // Check for request forgeries.
            $this->checkAuth();
            $this->checkAdminAuth();
            $app            = Factory::getApplication();
            $template_name  = Validate::template($app->input->get('template', NULL, 'RAW'), true);
            $filename       = Validate::layoutName($app->input->get('name', NULL, 'RAW'));
            $type           = Validate::layoutType($app->input->get('type', 'layouts', 'RAW'));
            $repository     = Repository::get();
            $layoutData     = $app->input->post->get('data', '', 'RAW');
            if (!Helper::isJsonString($layoutData)) {
                throw new \Exception('Invalid JSON string', 400);
            }

            $layout = [
                'title' => $app->input->post->get('title', 'layout', 'RAW'),
                'desc' => $app->input->post->get('desc', '', 'RAW'),
                'thumbnail' => basename(str_replace('\\', '/', (string) $app->input->post->get('thumbnail_old', '', 'RAW'))),
                'data' => \json_decode($layoutData, true),
            ];

            // Validate layout data
            if (empty($layout['data']['devices']) || empty($layout['data']['sections'])) {
                throw new \Exception('Invalid layout data. Sections or Devices is empty', 400);
            }

            $default = $app->input->post->get('default', '', 'RAW');

            // Nobody saves over a layout that somebody else has checked out.
            Draft::assertEditable($default === 'true' ? 'default' : $filename, $template_name, $type);

            if ($default === 'true') {
                $layout_name = 'default';
                // Rename old default layout
                if ($repository->exists('default', $template_name, $type)) {
                    $repository->rename('default', uniqid(OutputFilter::stringURLSafe('default').'-'), $template_name, $type);
                }
            } elseif (!$filename) {
                $layout_name = uniqid(OutputFilter::stringURLSafe($layout['title']).'-');
            } else {
                $layout_name = $filename;
            }

            $thumbnail_file =   $app->input->files->get('thumbnail', NULL, 'raw');

            if (\is_array($thumbnail_file)) {
                // Make sure that file uploads are enabled in php.
                if (!(bool) \ini_get('file_uploads')) {
                    throw new \Exception('File upload is not enabled in PHP', 400);
                }
                // Is the PHP tmp directory missing?
                if ($thumbnail_file['error'] && ($thumbnail_file['error'] == UPLOAD_ERR_NO_TMP_DIR)) {
                    throw new \Exception('There was an error uploading this thumbnail to the server.', 400);
                }
                $pathinfo = pathinfo($thumbnail_file['name']);
                $uploadedFileExtension = $pathinfo['extension'];
                $uploadedFileExtension = strtolower($uploadedFileExtension);
                $validExts  =   ['jpg', 'jpeg', 'png', 'bmp'];
                if (!in_array($uploadedFileExtension, $validExts)) {
                    throw new \Exception(Text::_('INVALID EXTENSION'));
                }

                $fileTemp       = $thumbnail_file['tmp_name'];
                $thumbnail      = file_get_contents($fileTemp);
                if ($layout['thumbnail'] != '' && file_exists(JPATH_SITE . "/media/templates/site/$template_name/images/$type/".$layout['thumbnail'])) {
                    File::delete(JPATH_SITE . "/media/templates/site/$template_name/images/$type/".$layout['thumbnail']);
                }
                $layout['thumbnail'] = $layout_name.'.'.$uploadedFileExtension;
                Helper::putContents(JPATH_SITE . "/media/templates/site/$template_name/images/$type/".$layout['thumbnail'], $thumbnail);
                File::delete($fileTemp);
            }
            $layout['name'] = $layout_name;
            $repository->save($layout_name, $template_name, $type, $layout);
            // The editor keeps the layout checked out: their working copy follows what was saved.
            Draft::rebase($layout_name, (string) $template_name, $type, $layout['data']);
            $this->response($layout + ['warning' => Helper\CustomCss::warning($layout['data'])]);
        } catch (\Exception $e) {
            $this->errorResponse($e);
        }
        return true;
    }

    /**
     * The layout a check-out or check-in request of the Layout Builder is about: a named layout
     * (type, template, name) or, with type "style", the layout inside a template style (name is
     * the id of the style). Null when layouts cannot be checked out on this site.
     */
    protected function lockTarget(): ?Builder\Target
    {
        if (!Draft::available()) {
            return null;
        }
        $input = Factory::getApplication()->input;
        $type  = (string) $input->get('type', 'layouts', 'RAW');
        $name  = (string) $input->get('name', '', 'RAW');
        if ($type === Builder\Target::TYPE_STYLE) {
            return Builder\Target::ofStyle((int) $name);
        }

        return new Builder\Target($type, (string) $input->get('template', '', 'RAW'), $name);
    }

    /**
     * Check a layout out for the Layout Builder in Template Options, the way the front-end
     * builder does: nobody else can edit it until it is checked in. Answers with code 423 and
     * the name of the editor when somebody else has it.
     */
    protected function checkoutLayout(): true
    {
        try {
            $this->checkAuth();
            $this->checkAdminAuth();
            $target = $this->lockTarget();
            $taken  = false;
            if ($target !== null) {
                $userId = (int) Factory::getApplication()->getIdentity()->id;
                $drafts = new Draft();
                // The same user may have the layout open in the front-end builder, in another
                // window. That lock is not this page's to give back when it is left.
                $taken  = $drafts->lockedBy($target->name, $target->template, $target->type) !== $userId;
                if ($taken) {
                    $saved = $target->read();
                    $drafts->checkout($target->name, $target->template, $target->type, $userId, $saved, Builder\Target::hash($saved));
                } elseif ($drafts->heldUnchanged($target->name, $target->template, $target->type, $userId)) {
                    // A lock of the user without any change in the builder: most likely this
                    // page was closed before without checking the layout in (the browser was
                    // closed or it crashed). The page takes it over, so it is given back this
                    // time. A builder window that is still open takes the layout again with
                    // its next change.
                    $taken = true;
                }
            }
            // "locked" tells the page that it holds the lock and has to check the layout in again.
            $this->response(['locked' => $taken]);
        } catch (\Exception $e) {
            $this->errorResponse($e);
        }
        return true;
    }

    /**
     * Check a layout in again when the Layout Builder in Template Options is done with it.
     */
    protected function checkinLayout(): true
    {
        try {
            $this->checkAuth();
            $this->checkAdminAuth();
            $target = $this->lockTarget();
            if ($target !== null) {
                (new Draft())->leave($target->name, $target->template, $target->type, (int) Factory::getApplication()->getIdentity()->id);
            }
            $this->response(['locked' => false]);
        } catch (\Exception $e) {
            $this->errorResponse($e);
        }
        return true;
    }

    protected function deleteLayouts(): true
    {
        try {
            // Check for request forgeries.
            $this->checkAuth();
            $this->checkAdminAuth();
            $app            = Factory::getApplication();
            $template_name  = Validate::template($app->input->get('template', NULL, 'RAW'));
            $layouts        = $app->input->get('layouts', array(), 'RAW');
            $layouts        = array_map(function ($layout) {
                return Validate::layoutName($layout, true);
            }, is_array($layouts) ? array_values($layouts) : []);
            $type           = Validate::layoutType($app->input->get('type', 'layouts', 'RAW'));
            $lock_template  = $template_name ?: (string) Framework::getTemplate()->template;
            foreach ($layouts as $layout) {
                Draft::assertEditable($layout, $lock_template, $type);
            }
            if ($type === 'main_layouts' && !empty($layouts)) {
                $layout = $layouts[0];
                $db = Factory::getContainer()->get(DatabaseInterface::class);
                $query = $db->getQuery(true);
                $query->select('id, title')
                    ->from('#__template_styles')
                    ->where('template = ' . $db->quote($template_name))
                    ->where('client_id = 0');
                $db->setQuery($query);
                $template_styles = $db->loadObjectList();
                if ($template_styles) {
                    foreach ($template_styles as $style) {
                        if (file_exists(JPATH_SITE . "/media/templates/site/$template_name/params/{$style->id}.json")) {
                            $params = \json_decode(file_get_contents(JPATH_SITE . "/media/templates/site/$template_name/params/{$style->id}.json"), true);
                            if (isset($params['layout']) && $params['layout'] === $layout) {
                                throw new \Exception(Text::sprintf('TPL_ASTROID_SYSTEM_DELETE_MESSAGES_LAYOUT_USE_IN_TEMPLATE', $style->title));
                            }
                        }
                    }
                }
                $query = $db
                    ->getQuery(true)
                    ->select('title, params')
                    ->from('#__menu')
                    ->where('client_id = 0')
                    ->where('parent_id <> 0');
                $db->setQuery($query);
                $menus = $db->loadObjectList();
                if ($menus) {
                    foreach ($menus as $menu) {
                        $params = \json_decode($menu->params, true);
                        if (isset($params['astroidlayout']) && $params['astroidlayout'] === $layout) {
                            throw new \Exception(Text::sprintf('TPL_ASTROID_SYSTEM_DELETE_MESSAGES_LAYOUT_USE_IN_MENU', $menu->title));
                        }
                    }
                }
            }
            if (Layout::deleteDatalayouts($layouts, $template_name, $type)) {
                Draft::forget($layouts, $lock_template, $type);
                $this->response(['message' => Text::_('TPL_ASTROID_SYSTEM_MESSAGES_LAYOUT_DELETE'), 'status' => 'success', 'code' => 200], true);
            } else {
                throw new \Exception(Text::_('TPL_ASTROID_SYSTEM_MESSAGES_LAYOUT_DELETE_ERROR'));
            }
        } catch (\Exception $e) {
            $this->errorResponse($e);
        }
        return true;
    }

    protected function getcategories(): void
    {
        $this->checkAdminAuth();
        $this->response(Utility::getCategories());
    }

    /**
     * The pages a link field can pick from (action=items), or the title of the page a saved
     * link opens (action=title).
     */
    protected function links(): void
    {
        $this->checkAdminAuth();
        $input = Factory::getApplication()->input;
        if ($input->get('action', 'items', 'CMD') === 'title') {
            $this->response(Helper\Link::describe($input->get('link', '', 'RAW')));
        }
        $this->response(Helper\Link::items($input->get('source', 'menu', 'CMD'), $input->get('search', '', 'STRING'), $input->get('offset', 0, 'UINT')));
    }

    protected function search(): void
    {
        $this->checkAdminAuth();
        $search = Factory::getApplication()->input->get('search', '', 'RAW');
        switch ($search) {
            case 'icon':
                $this->response(self::icons());
                break;
            default:
                throw new \Exception('Bad Request', 400);
                break;
        }
    }

    protected function googleFonts(): void
    {
        $this->checkAdminAuth();
        $this->format = 'html'; // Response Format
        $this->response(\json_encode(Helper\Font::getAllFonts()));
    }

    protected function icons() : void
    {
        $this->checkAdminAuth();
        $source = Factory::getApplication()->input->get('source', '', 'ALNUM');
        if ($this->format == 'html') {
            $this->format = 'json';
            $return = ['success' => true];
            if ($source === 'astroid') {
                $return['results'] = Helper\Font::fontAstroidIcons();
            } else {
                $return['results'] = Helper\Font::fontAwesomeIcons(true);
            }

            $this->response($return, true);
        } else {
            if ($source === 'astroid') {
                $this->response(Helper\Font::fontAstroidIcons());
            } else {
                $this->response(Helper\Font::fontAwesomeIcons());
            }
        }
    }

    protected function manager(): void
    {
        $this->checkAdminAuth();
        $this->format = 'html'; // Response Format
        $document = Framework::getDocument();
        $template = Framework::getTemplate();
 
        Framework::getDebugger()->log('Loading Forms');
        $form = Framework::getForm();
        Helper::triggerEvent('onBeforeAstroidFormLoad', ['template' => &$template, 'form' => &$form]);
        $form->loadOptions(JPATH_LIBRARIES . '/astroid/framework/options');
        Helper::triggerEvent('onBeforeAstroidTemplateFormLoad', ['template' => &$template, 'form' => &$form]);
        $form->loadOptions(JPATH_SITE . '/templates/' . $template->template . '/astroid/options');
        $form->loadOptions(JPATH_SITE . '/media/templates/site/' . $template->template . '/astroid/options');
        Helper::triggerEvent('onAfterAstroidTemplateFormLoad', ['template' => &$template, 'form' => &$form]);
        Framework::getDebugger()->log('Loading Forms');

        $this->checkAndRedirect(); // Auth
        $form->loadParams($template->getParams());

        Framework::getDebugger()->log('Loading Languages');
        Helper::loadLanguage('tpl_' . ASTROID_TEMPLATE_NAME);
        Helper::loadLanguage(ASTROID_TEMPLATE_NAME);
        Helper::loadLanguage('mod_menu');
        Framework::getDebugger()->log('Loading Languages');
        $document->addScript('media/system/js/core.min.js');
        $document->addScript('media/system/js/keepalive.min.js');
        $document->addScript('vendor/bootstrap/js/bootstrap.bundle.min.js', 'body');
        $document->addScript('vendor/manager/dist/index.js', 'body', [], [], 'module');

        $config = Helper\Constants::manager_configs();
        $document->addScriptOptions('astroid_lib', $config);

        $document->addScriptOptions('astroid_lang', Helper::getLanguageStrings());

        // Prepare content
        $form_content = array();
        $form = Framework::getForm();
        foreach ($form->getFieldsets() as $key => $fieldset) {
            $fields = $form->getFields($key);
            // Ordering
            $fieldsArr = [];
            $order = 1;
            $orders = [];
            $reorders = [];

            foreach ($fields as $key => $field) {
                // Ordering
                $ordering = $field->getAttribute('after', '');
                if (empty($ordering)) {
                    $fieldsArr[] = $field;
                    $orders[$field->name] = $order++;
                } else {
                    if (isset($orders[$ordering])) {
                        $fieldsArr[] = $field;
                        $orders[$field->name] = $orders[$ordering];

                    } else {
                        $reorders[] = $field;
                    }
                }
            }
            // Reorder group
            foreach ($reorders as &$reorder) {
                $ordering = $reorder->getAttribute('after', '');
                $reorder->ordering = $orders[$ordering];
                $fieldsArr[] = $reorder;
            }
            $groups = [];
            foreach ($fieldsArr as $key => $field) {
                if ($field->type == 'astroidgroup') {
                    $groups[$field->fieldname] = ['title' => Text::_($field->getAttribute('title', '')), 'icon' => $field->getAttribute('icon', ''), 'description' => Text::_($field->getAttribute('description', '')), 'fields' => [], 'help' => $field->getAttribute('help', ''), 'option-type' => $field->getAttribute('option-type', '')];
                }
            }

            $groups['none'] = ['fields' => []];

            foreach ($fieldsArr as $key => $field) {
                if ($field->type == 'astroidgroup') {
                    continue;
                }

                if (empty($field->getAttribute('name'))) {
                    continue;
                }
                $input = $field->input ? trim(str_replace('ng-media-class', 'ng-class', $field->input)) : $field->input;
                $js_input   =   json_decode($input);
                $field_group = $field->getAttribute('astroidgroup', 'none');
                $field_tmp  =   [
                    'id'            =>  $field->id,
                    'name'          =>  $field->fieldname,
                    'value'         =>  $field->value,
                    'label'         =>  Text::_($field->getAttribute('label')),
                    'description'   =>  Text::_($field->getAttribute('description')),
                    'input'         =>  $input,
                    'type'          =>  'string',
                    'group'         =>  $fieldset->name,
                    'ngShow'        =>  Helper::replaceRelationshipOperators($field->getAttribute('ngShow')),
                    'help'          =>  $field->getAttribute('help', ''),
                ];

                if (json_last_error() === JSON_ERROR_NONE) {
                    $field_tmp['input']     =   $js_input;
                    $field_tmp['type']      =   'json';
                }
                $groups[$field_group]['fields'][] = $field_tmp;

            }
            // Get sidebar data
            $fieldset->label    = Text::_($fieldset->label);
            $fieldset->childs   = $groups;
            $form_content[] = $fieldset;
        }
        $document->addScriptOptions('astroid_content', $form_content);

        // styles
        $stylesheets = ['vendor/manager/dist/index.css', 'media/astroid/assets/vendor/fontawesome/css/all.min.css', 'media/astroid/assets/vendor/linearicons/font.min.css'];
        $document->addStyleSheet($stylesheets, ['rel' => 'stylesheet', 'type' => 'text/css'], 0);
        if (!$config['hide_preview_font']) {
            $document->addStyleSheet('https://fonts.gstatic.com', ['rel' => 'preconnect']);
        }

        Helper::triggerEvent('onBeforeAstroidAdminRender', ['template' => &$template]);

        Framework::getDebugger()->log('Getting Manager');
        $layout = new FileLayout('manager.index', ASTROID_LAYOUTS);
        $html = $layout->render();
        $html = Includer::run($html);
        Framework::getDebugger()->log('Getting Manager');
        $this->response($html);
    }

    protected function getArticleFormTemplate(): true
    {
        try {
            $this->checkAdminAuth();
            $app            = Factory::getApplication();
            $template_id    = $app->input->get('id', NULL, 'RAW');
            $this->response(Helper::getFormTemplate('article', $template_id));
        } catch (\Exception $e) {
            $this->errorResponse($e);
        }
        return true;
    }

    protected function getAstroidPromotion(): void
    {
        $this->checkAdminAuth();
        if (!Helper::isPro()) {
            $this->response(Helper::getPromotions());
        } else {
            $this->response([]);
        }
    }

    protected function clearCache(): void
    {
        $this->checkAnyAuth();
        $this->checkAdminAuth();
	    $app = Factory::getApplication();
	    $tpl = $app->input->get('template', '');
		if (empty($tpl)) {
			$tpl_folders    =   Folder::folders(JPATH_ROOT.DIRECTORY_SEPARATOR.'templates');
			if ($tpl_folders && count($tpl_folders)) {
				foreach ($tpl_folders as $tpl_item) {
					if (file_exists(JPATH_ROOT.DIRECTORY_SEPARATOR.'media/templates/site'.DIRECTORY_SEPARATOR.$tpl_item.DIRECTORY_SEPARATOR.'astroid'.DIRECTORY_SEPARATOR.'default.json') || file_exists(JPATH_ROOT.DIRECTORY_SEPARATOR.'templates'.DIRECTORY_SEPARATOR.$tpl_item.DIRECTORY_SEPARATOR.'astroid'.DIRECTORY_SEPARATOR.'default.json')) {
						Helper::clearCacheByTemplate($tpl_item);
					}
				}
			}
		} else {
			$template = Framework::getTemplate()->template;
			Helper::clearCacheByTemplate($template);
		}
        $this->response(['message' => Text::_('TPL_ASTROID_SYSTEM_MESSAGES_CACHE')]);
    }

    protected function clearJoomlaCache(): void
    {
        $this->checkAnyAuth();
        $this->checkAdminAuth();
        Helper::clearJoomlaCache();
        $this->response(['message' => Text::_('TPL_ASTROID_SYSTEM_MESSAGES_JCACHE')]);
    }

    public function addTemplateLabels(): void
    {
        $this->checkAdminAuth();
        $app = Factory::getApplication();
        $option = $app->input->get('option', '');
        $view = $app->input->get('view', '');
        if (!($option == 'com_templates' && ($view == 'styles' || empty($view)))) {
            return;
        }

        $body = $app->getBody();
        $astroid_templates = Helper\Template::getAstroidTemplates();
        $body = preg_replace_callback('/(<a\s[^>]*href=")([^"]*)("[^>]*>)(.*)(<\/a>)/siU', function ($matches) use ($astroid_templates) {
            $html = $matches[0];
            if (strpos($matches[2], 'task=style.edit')) {
                $uri = new Uri($matches[2]);
                $id = (int) $uri->getVar('id');
                if ($id && in_array($uri->getVar('option'), array('com_templates')) && (in_array($id, $astroid_templates))) {
                    $html = $matches[1] . $uri . $matches[3] . $matches[4] . $matches[5];
                    $html .= ' <span class="label" style="background: rgba(0, 0, 0, 0) linear-gradient(to right, #8E2DE2, #4A00E0) repeat scroll 0 0; color:#fff;padding-left: 10px;padding-right: 10px;margin-left: 5px;border-radius: 30px;box-shadow: 0 0 20px rgba(0, 0, 0, 0.20);display: inline-block;">Astroid</span>';
                }
            }
            return $html;
        }, $body);
        $app->setBody($body);
    }

    public function importpreset(): void
    {
        try {
            // Check for request forgeries.
            $this->checkAuth();
            $this->checkAdminAuth();
            $app = Factory::getApplication();
            $template_name  = Validate::template($app->input->get('template', NULL, 'RAW'), true);
            $presets_path   = JPATH_SITE . "/media/templates/site/$template_name/astroid";
            $preset = [
                'title' => $app->input->post->get('title', '', 'RAW'),
                'desc' => $app->input->post->get('desc', '', 'RAW'),
                'thumbnail' => '', 'demo' => '',
                'preset' => ''
            ];

            $file =   $app->input->files->get('file', NULL, 'raw');

            $fileError = $file['error'];
            if ($fileError > 0) {
                switch ($fileError) {
                    case 1:
                        throw new \Exception(Text::_('ASTROID_ERROR_LARGE_FILE'));
                        break;

                    case 2:
                        throw new \Exception(Text::_('ASTROID_ERROR_FILE_HTML_ALLOW'));
                        break;

                    case 3:
                        throw new \Exception(Text::_('ASTROID_ERROR_FILE_PARTIAL_ALLOW'));
                        break;

                    case 4:
                        throw new \Exception(Text::_('ASTROID_ERROR_NO_FILE'));
                        break;
                }
            }

            $pathinfo = pathinfo($file['name']);
            $uploadedFileExtension = $pathinfo['extension'];
            $uploadedFileExtension = strtolower($uploadedFileExtension);
            if ($uploadedFileExtension != 'json' && $uploadedFileExtension != 'zip') {
                throw new \Exception(Text::_('INVALID EXTENSION').': '.$uploadedFileExtension);
            }

            $fileTemp = $file['tmp_name'];
            if ($uploadedFileExtension == 'zip') {
                $zip = new \Joomla\Archive\Zip();
                $tmpPath = $app->get('tmp_path', JPATH_SITE . '/tmp');
                $zipFolder = \uniqid('astroid-preset-', true);
                $zipPath = Path::clean($tmpPath . '/' . $zipFolder);
                try {
                    if ($zip->extract($fileTemp, $zipPath)) {
                        if (is_dir($zipPath . '/presets')) {
                            $files = Folder::files($zipPath . '/presets', '\.json$');
                            if (!empty($files) && !is_dir( $presets_path . '/presets' ) ) {
                                Folder::create( $presets_path . '/presets' );
                            }
                            foreach ($files as $file) {
                                File::copy($zipPath . '/presets/' . $file, $presets_path . '/presets/' . $file);
                            }
                        }

                        // Move Main Layout Presets
                        if (is_dir($zipPath . '/main_layouts')) {
                            $files = Folder::files($zipPath . '/main_layouts', '\.json$');
                            if (!empty($files) && !is_dir( $presets_path . '/main_layouts' ) ) {
                                Folder::create( $presets_path . '/main_layouts' );
                            }
                            foreach ($files as $file) {
                                File::copy($zipPath . '/main_layouts/' . $file, $presets_path . '/main_layouts/' . $file);
                            }
                        }

                        // Move Sub Layout Presets
                        if (is_dir($zipPath . '/layouts')) {
                            $files = Folder::files($zipPath . '/layouts', '\.json$');
                            if (!empty($files) && !is_dir( $presets_path . '/layouts' ) ) {
                                Folder::create( $presets_path . '/layouts' );
                            }
                            foreach ($files as $file) {
                                File::copy($zipPath . '/layouts/' . $file, $presets_path . '/layouts/' . $file);
                            }
                        }

                        // Move Article Layout Presets
                        if (is_dir($zipPath . '/article_layouts')) {
                            $files = Folder::files($zipPath . '/article_layouts', '\.json$');
                            if (!empty($files) && !is_dir( $presets_path . '/article_layouts' ) ) {
                                Folder::create( $presets_path . '/article_layouts' );
                            }
                            foreach ($files as $file) {
                                File::copy($zipPath . '/article_layouts/' . $file, $presets_path . '/article_layouts/' . $file);
                            }
                        }

                    }
                } finally {
                    // Always remove the extracted files, also when the extraction or a copy failed.
                    if (is_dir($zipPath)) {
                        Folder::delete($zipPath);
                    }
                }
            } else {
                $dataFile = file_get_contents($fileTemp);
                $config = \json_decode($dataFile, true);
                if (\json_last_error() === JSON_ERROR_NONE) {
                    if (!isset($config['preset'])) {
                        $preset['preset'] = $dataFile;
                    } else {
                        $preset['preset'] = $config['preset'];
                    }
                } else {
                    throw new \Exception(Text::_('INVALID FILETYPE'));
                }

                $presetDir = $presets_path . '/presets';
                if (!is_dir($presetDir)) {
                    Folder::create($presetDir);
                }
                $uploadPath = $presetDir . '/' . $pathinfo['filename'] . '.' . $uploadedFileExtension;
                Helper::putContents($uploadPath, \json_encode($preset));
            }

            unlink($fileTemp);
            $this->response($pathinfo['filename']);
        } catch (\Exception $e) {
            $this->errorResponse($e);
        }
    }

    public function loadpreset(): void
    {
        try {
            // Check for request forgeries.
            $this->checkAuth();
            $this->checkAdminAuth();
            $app = Factory::getApplication();
            $template_name  = Validate::template($app->input->get('template', NULL, 'RAW'), true);
            $presets_path   = Path::clean(JPATH_SITE . "/media/templates/site/$template_name/astroid/presets/");
            $file           = Validate::fileName($app->input->post->get('name', '', 'RAW'));
            $json           = file_get_contents($presets_path.$file.'.json');
            if (!$json) {
                throw new \Exception(Text::_('JOLLYANY_LOAD_PRESET_FILE_ERROR').': '.$presets_path.$file.'.json');
            }
            $data = \json_decode($json, true);
            if (!isset($data['preset']) || empty($data['preset'])) {
                throw new \Exception(Text::_('JOLLYANY_PRESET_EMPTY_ERROR'));
            }
            $this->response($data['preset']);
        } catch (\Exception $e) {
            $this->errorResponse($e);
        }
    }

    public function removepreset(): void
    {
        try {
            // Check for request forgeries.
            $this->checkAuth();
            $this->checkAdminAuth();
            $app = Factory::getApplication();
            $template_name  = Validate::template($app->input->get('template', NULL, 'RAW'), true);
            $presets_path   = Path::clean(JPATH_SITE . "/media/templates/site/$template_name/astroid/presets/");
            $file           = Validate::fileName($app->input->post->get('name', '', 'RAW'));
            $file_name      = $presets_path.$file.'.json';
            if (file_exists($file_name)) {
                File::delete($file_name);
            }
            $this->response('Preset Removed!');
        } catch (\Exception $e) {
            $this->errorResponse($e);
        }
    }

    public function exportpreset(): void
    {
        try {
            // Check for request forgeries.
            $this->checkAuth();
            $this->checkAdminAuth();
            $app = Factory::getApplication();
            $template_name  = Validate::template($app->input->get('template', NULL, 'RAW'), true);
            $presets_path   = Path::clean(JPATH_SITE . "/media/templates/site/$template_name/astroid");
            $file           = Validate::fileName($app->input->post->get('name', '', 'RAW'));
            $file_name      = $presets_path.'/presets/'.$file.'.json';
            if (!file_exists($file_name)) {
                throw new \Exception('Preset file not found');
            }
            $arrayFiles = array();
            $arrayFiles[] = [
                'name' => 'presets/'.$file.'.json',
                'data' => file_get_contents($file_name)
            ];

            // Add Main Layout Preset
            $mainLayoutPresets = Layout::getLayoutPresets('main_layouts', $template_name);
            foreach ($mainLayoutPresets as $mainLayoutPreset) {
                $arrayFiles[] = [
                    'name' => 'main_layouts/' . $mainLayoutPreset,
                    'data' => file_get_contents(Path::clean($presets_path.'/main_layouts/'.$mainLayoutPreset))
                ];
            }

            // Add Sub Layout Preset
            $layoutPresets = Layout::getLayoutPresets('layouts', $template_name);
            foreach ($layoutPresets as $layoutPreset) {
                $arrayFiles[] = [
                    'name' => 'layouts/' . $layoutPreset,
                    'data' => file_get_contents(Path::clean($presets_path.'/layouts/'.$layoutPreset))
                ];
            }

            // Add Article Layout Preset
            $articleLayoutPresets = Layout::getLayoutPresets('article_layouts', $template_name);
            foreach ($articleLayoutPresets as $articleLayoutPreset) {
                $arrayFiles[] = [
                    'name' => 'article_layouts/' . $articleLayoutPreset,
                    'data' => file_get_contents(Path::clean($presets_path.'/article_layouts/'.$articleLayoutPreset))
                ];
            }

            // Some hosts' WAF block downloads from /tmp, so the archive is written to the
            // template media folder instead.
            $exportDir = Path::clean($presets_path . '/export');
            if (!is_dir($exportDir)) {
                Folder::create($exportDir);
            }
            // Remove stale exports (older than one hour)
            foreach (glob($exportDir . '/*.zip') ?: [] as $oldZip) {
                if (is_file($oldZip) && filemtime($oldZip) < time() - 3600) {
                    @unlink($oldZip);
                }
            }

            $zipFile = basename($file) . '-' . date('YmdHis') . '.zip';
            $zipPath = $exportDir . '/' . $zipFile;
            $zip = new \Joomla\Archive\Zip();

            $ok = $zip->create($zipPath, $arrayFiles);

            if (!$ok || !file_exists($zipPath)) {
                throw new \Exception('Unable to create zip file');
            }
            // The admin app downloads "<root_url>tmp/<response>"; the relative segment is
            // resolved by the browser so the request no longer touches /tmp.
            $this->response('../media/templates/site/' . rawurlencode($template_name) . '/astroid/export/' . rawurlencode($zipFile));
        } catch (\Exception $e) {
            $this->errorResponse($e);
        }
    }

    public function getFreeTemplates(): true
    {
        try {
            $this->checkAdminAuth();
            // Check for request forgeries.
            $json_file   = Path::clean(JPATH_SITE . "/media/astroid/assets/json/templates.json");
            if (file_exists($json_file)) {
                $json = file_get_contents($json_file);
                $this->response(\json_decode($json, true));
            } else {
                throw new \Exception(Text::_('Template file is not available'));
            }
        } catch (\Exception $e) {
            $this->errorResponse($e);
        }
        return true;
    }

    public function installTemplate(): true
    {
        try {
            // Check for request forgeries.
            $this->checkAuth();
            $this->checkAdminAuth();
            $app = Factory::getApplication();
            // Installing extensions is reserved to users who may use the Joomla installer.
            if (!$app->getIdentity()->authorise('core.manage', 'com_installer')) {
                throw new \Exception(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
            $template_url  = trim((string) $app->input->post->get('url', '', 'RAW'));
            // Only packages listed in the free templates list can be installed from here.
            if (!in_array($template_url, $this->getFreeTemplateDownloads(), true)) {
                throw new \Exception(Text::_('ASTROID_INSTALL_INVALID_URL'), 403);
            }
            $result = Helper\Install::InstallUrl($template_url, ['template']);
            if (!is_array($result)) {
                throw new \Exception(Text::_('ASTROID_UNABLE_TO_FIND_INSTALL_PACKAGE'));
            }

            if ($result['type'] == 'error') {
                throw new \Exception($result['msg']);
            }
            $app->enqueueMessage($result['msg'], 'error');
            $this->response($result['msg']);
        } catch (\Exception $e) {
            $this->errorResponse($e);
        }
        return true;
    }

    /**
     * Download URLs of the templates listed in the free templates list.
     *
     * @return  array
     */
    protected function getFreeTemplateDownloads(): array
    {
        $json_file = Path::clean(JPATH_SITE . "/media/astroid/assets/json/templates.json");
        if (!file_exists($json_file)) {
            return [];
        }
        $downloads = [];
        $walk = function ($data) use (&$walk, &$downloads) {
            if (!is_array($data)) {
                return;
            }
            foreach ($data as $key => $value) {
                if ($key === 'download' && is_string($value) && $value !== '') {
                    $downloads[] = $value;
                } elseif (is_array($value)) {
                    $walk($value);
                }
            }
        };
        $walk(\json_decode((string) file_get_contents($json_file), true));
        return array_values(array_unique($downloads));
    }

    /**
     * Check if current request is in administrator and in com_templates (styles or default view)
     *
     * @return  bool
     */
    protected function isAdminTemplates(): bool
    {
        $app = Factory::getApplication();

        // Ensure we are in the administrator application
        if (!$app->isClient('administrator')) {
            return false;
        }

        $option = $app->input->get('option', '');
        $view   = $app->input->get('view', '');

        return ($option === 'com_templates' && ($view === 'styles' || $view === ''));
    }
}
