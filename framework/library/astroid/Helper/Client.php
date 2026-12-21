<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2023 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Helper;

use Astroid\Framework;
use Astroid\Helper;
use Joomla\CMS\Uri\Uri;
use Joomla\Filesystem\Folder;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Path;
use Joomla\Registry\Registry;
use Joomla\CMS\Factory;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\User\User;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Version;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;

defined('_JEXEC') or die;

class Client
{
    protected $format = 'json';

    public function __construct()
    {
        $this->format = Factory::getApplication()->input->get('format', 'json', 'RAW');
    }

    protected function responseMime()
    {
        $mime_types = array(
            'txt' => 'text/plain',
            'htm' => 'text/html',
            'html' => 'text/html',
            'php' => 'text/html',
            'css' => 'text/css',
            'js' => 'application/javascript',
            'json' => 'application/json',
            'xml' => 'application/xml',
            'swf' => 'application/x-shockwave-flash',
            'flv' => 'video/x-flv',

            // images
            'png' => 'image/png',
            'jpe' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'jpg' => 'image/jpeg',
            'gif' => 'image/gif',
            'bmp' => 'image/bmp',
            'ico' => 'image/vnd.microsoft.icon',
            'tiff' => 'image/tiff',
            'tif' => 'image/tiff',
            'svg' => 'image/svg+xml',
            'svgz' => 'image/svg+xml',

            // archives
            'zip' => 'application/zip',
            'rar' => 'application/x-rar-compressed',
            'exe' => 'application/x-msdownload',
            'msi' => 'application/x-msdownload',
            'cab' => 'application/vnd.ms-cab-compressed',

            // audio/video
            'mp3' => 'audio/mpeg',
            'qt' => 'video/quicktime',
            'mov' => 'video/quicktime',

            // adobe
            'pdf' => 'application/pdf',
            'psd' => 'image/vnd.adobe.photoshop',
            'ai' => 'application/postscript',
            'eps' => 'application/postscript',
            'ps' => 'application/postscript',

            // ms office
            'doc' => 'application/msword',
            'rtf' => 'application/rtf',
            'xls' => 'application/vnd.ms-excel',
            'ppt' => 'application/vnd.ms-powerpoint',

            // open office
            'odt' => 'application/vnd.oasis.opendocument.text',
            'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        );

        $type = isset($mime_types[$this->format]) ? $mime_types[$this->format] : $mime_types['json'];

        header('Content-Type: ' . $type);
    }

    protected function response($data, $raw = false)
    {
        $this->responseMime();
        switch ($this->format) {
            case 'json':
                if (!$raw) {
                    $return = [];
                    $return['status'] = 'success';
                    $return['code'] = 200;
                    $return['data'] = $data;
                } else {
                    $return = $data;
                }
                $data = \json_encode($return);
                break;
        }
        echo $data;
        exit();
    }

    protected function errorResponse(\Throwable $e)
    {
        $e = self::publicException($e);
        $this->responseMime();
        switch ($this->format) {
            case 'json':
                $return = [];
                $return['status'] = 'error';
                $return['code'] = $e->getCode();
                $return['message'] = $e->getMessage();
                $data = \json_encode($return);
                break;
            default:
                $data = $e->getCode() . ' : ' . $e->getMessage();
                break;
        }
        echo $data;
        exit();
    }

    /**
     * Database, filesystem and mail errors can contain queries, paths or server details:
     * log them and send a generic message to the browser, unless debug is on.
     */
    public static function publicException(\Throwable $e): \Exception
    {
        $internal = $e instanceof \Error
            || $e instanceof \Joomla\Database\Exception\ExecutionFailureException
            || $e instanceof \Joomla\Database\Exception\ConnectionFailureException
            || $e instanceof \Joomla\Filesystem\Exception\FilesystemException
            || $e instanceof \PHPMailer\PHPMailer\Exception
            || $e instanceof \mysqli_sql_exception
            || $e instanceof \PDOException
            || $e instanceof \ErrorException;
        if (!$internal) {
            return $e instanceof \Exception ? $e : new \Exception($e->getMessage(), (int) $e->getCode());
        }
        Log::add(get_class($e) . ': ' . $e->getMessage(), Log::ERROR, 'astroid');
        if (\defined('JDEBUG') && JDEBUG) {
            return $e instanceof \Exception ? $e : new \Exception($e->getMessage());
        }
        return new \Exception(Text::_('ASTROID_AJAX_ERROR_SERVER'), 500);
    }

    public function execute($task)
    {
        try {
            $func = Helper::classify((string) $task);
            if (!$this->isAjaxTask($func)) {
                return;
            }
            Helper::loadLanguage('astroid');
            $this->$func();
        } catch (\Throwable $e) {
            $this->errorResponse($e);
        }
    }

    /**
     * Only AJAX task methods can be called through ?astroid=: no event handlers, helpers or methods that need arguments.
     */
    protected function isAjaxTask(string $func): bool
    {
        if ($func === '' || !preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $func) || !method_exists($this, $func)) {
            return false;
        }
        $method = new \ReflectionMethod($this, $func);
        $name   = strtolower($method->getName());
        if ($method->isStatic() || $method->isPrivate() || $method->isConstructor() || $method->getNumberOfRequiredParameters() > 0 || str_starts_with($name, 'on')) {
            return false;
        }
        $internal = ['execute', 'isajaxtask', 'publicexception', 'response', 'errorresponse', 'responsemime', 'checkauth', 'checkanyauth', 'checkadminauth', 'checkandredirect', 'addtemplatelabels', 'isadmintemplates', 'getfreetemplatedownloads'];
        return !in_array($name, $internal, true);
    }

    /** The fields of forms/custom.xml: code that is added to the page without filtering. */
    public const CUSTOM_CODE_FIELDS = ['astroid_trackingcode', 'astroid_beforehead', 'astroid_beforebody', 'astroid_customcss', 'astroid_customcssfiles', 'astroid_customjs', 'astroid_customjsfiles'];

    /**
     * Whether the user may add HTML and scripts that are not filtered: a Super User, or a member
     * of a group whose text filter (Global Configuration) is "No Filtering".
     */
    public static function canUseUnfilteredHtml(?User $user = null): bool
    {
        $user = $user ?: Factory::getApplication()->getIdentity();
        if (!$user || !$user->id) {
            return false;
        }
        if ($user->authorise('core.admin')) {
            return true;
        }
        $filters = ComponentHelper::getParams('com_config')->get('filters');
        foreach ($user->getAuthorisedGroups() as $groupId) {
            $filter = is_object($filters) ? ($filters->{$groupId} ?? null) : (is_array($filters) ? ($filters[$groupId] ?? null) : null);
            $type   = is_object($filter) ? ($filter->filter_type ?? '') : (is_array($filter) ? ($filter['filter_type'] ?? '') : '');
            if (strtoupper((string) $type) === 'NONE') {
                return true;
            }
        }
        return false;
    }

    protected function checkAuth()
    {
        if (!Session::checkToken()) {
            throw new \Exception(Text::_('ASTROID_AJAX_ERROR'));
        }
    }

    /**
     * Token check for requests that may be sent as GET or POST.
     */
    protected function checkAnyAuth()
    {
        if (!Session::checkToken('get') && !Session::checkToken('post')) {
            throw new \Exception(Text::_('ASTROID_AJAX_ERROR'));
        }
    }

    protected function checkAdminAuth()
    {
        $user = Factory::getApplication()->getIdentity();
        if (!$user->authorise('core.manage', 'com_templates')) {
            throw new \Exception('You are not authorized to access this page.', 403);
        }
    }

    protected function checkAndRedirect()
    {
        $user = Factory::getApplication()->getIdentity();
        if (!$user->id) {
            $uri = Uri::getInstance();
            $return = $uri->toString();
            Factory::getApplication()->redirect(Route::_('index.php?ast=' . urlencode(base64_encode($return))));
        }
    }

    public function onContentPrepareForm($form, &$data)
    {
        $pluginParams = Helper::getPluginParams();
        $astroid_dir = 'libraries/astroid';
        Helper::loadLanguage('astroid');
        $tabs_visibility = $pluginParams->get('tabs_visibility', 1);
        $frontendVisibility = $pluginParams->get('frontend_tabs_visibility', 1);
        $article_tabs_visibility = $pluginParams->get('article_tabs_visibility', ['article', 'blog', 'article_layout', 'opengraph']);
        if (is_string($article_tabs_visibility)) {
            if (Helper::isJsonString($article_tabs_visibility)) {
                $article_tabs_visibility = \json_decode($article_tabs_visibility, true);
            } else {
                $article_tabs_visibility = [];
            }
        }

        Form::addFormPath(JPATH_SITE . '/' . $astroid_dir . '/framework/forms');

        $loaded = false;

        if ($form->getName() == 'com_menus.item' && Framework::isAdmin()) {
            $form->loadFile('menu', false);
            $form->loadFile('banner', false);
            $form->loadFile('og', false);
            $form->loadFile('custom', false);
            if (!self::canUseUnfilteredHtml()) {
                // Only users whose text filter is "No Filtering" may add code to the page (see onContentBeforeSave).
                foreach (self::CUSTOM_CODE_FIELDS as $field) {
                    $form->setFieldAttribute($field, 'readonly', 'true', 'params');
                    $form->setFieldAttribute($field, 'description', 'ASTROID_CUSTOMCODE_UNFILTERED_ONLY', 'params');
                }
            }
            $loaded = true;
        }

        if ($form->getName() == 'com_content.article' && $tabs_visibility && !empty($article_tabs_visibility) && ((Framework::isSite() && $frontendVisibility) || Framework::isAdmin())) {
            if (Framework::isSite() && isset($data->attribs) && isset($data->params)) {
                $data->attribs = $data->params;
            }
            foreach ($article_tabs_visibility as $tab) {
                $form->loadFile($tab, false);
            }
            $loaded = true;
        }

        if ($form->getName() == 'com_categories.categorycom_content' && ((Framework::isSite() && $frontendVisibility) || Framework::isAdmin())) {
            $form->loadFile('category_blog', false);
            $loaded = true;
        }

        if ($form->getName() == 'com_menus.item' && (isset($data->request['option']) && $data->request['option'] == 'com_content') && (isset($data->request['view']) && $data->request['view'] == 'category') && (isset($data->request['layout']) && $data->request['layout'] == 'blog') && ((Framework::isSite() && $frontendVisibility) || Framework::isAdmin())) {
            $form->loadFile('menu_blog', false);
            $loaded = true;
        }
        if ($form->getName() == 'com_menus.item' && (isset($data->request['option']) && $data->request['option'] == 'com_content') && (isset($data->request['view']) && $data->request['view'] == 'featured') && ((Framework::isSite() && $frontendVisibility) || Framework::isAdmin())) {
            $form->loadFile('menu_blog', false);
            $loaded = true;
        }

        if ($form->getName() == 'com_users.user' || $form->getName() == 'com_admin.profile' && ((Framework::isSite() && $frontendVisibility) || Framework::isAdmin())) {
            $form->loadFile('author', false);
            $loaded = true;
        }

        Helper::triggerEvent('onAstroidAfterFormLoad', [&$form, &$data]);

        if (Version::MAJOR_VERSION === 4 && $loaded) {
            Factory::getDocument()->addScriptDeclaration('
            (function(){
                var fixed = false;
                var fixTabs = function () {
                    var items = document.querySelectorAll("[href^=\'#attrib-\']");
                    if (items.length) {
                        items.forEach(function (item) {
                            item.innerHTML = item.innerText;
                        });
                        fixed = true;
                    } else {
                        setTimeout(fixTabs, 50);
                    }
                }

                var body = document.body;
                if(body!==null){body.classList.add("astroidOnJ4");}

                window.addEventListener(\'DOMContentLoaded\', function(){
                    setTimeout(fixTabs, 50);
                });
            })();
            ');
        }

        Helper::triggerEvent('onAfterAstroidContentPrepareForm', [&$form, &$data]);
    }

    public function onContentBeforeSave($context, $table, $isNew, $data)
    {
        if ($context === 'com_menus.item' && !self::canUseUnfilteredHtml()) {
            // The custom code of a menu item is printed into the page as it is: keep what is stored.
            $stored = new Registry();
            if (!$isNew && !empty($table->id)) {
                $tblClone = clone $table;
                $tblClone->reset();
                if ($tblClone->load((int) $table->id)) {
                    $stored = new Registry($tblClone->params);
                }
            }
            $params = new Registry($table->params);
            foreach (self::CUSTOM_CODE_FIELDS as $field) {
                if ($stored->exists($field)) {
                    $params->set($field, $stored->get($field));
                } else {
                    $params->remove($field);
                }
            }
            $table->params = $params->toString();
        }
        if ($context === 'com_content.form' && Framework::isSite() && !$isNew) {
            $tblClone   = clone($table);

            $tblClone -> reset();
            $tblClone -> load($table -> get($table -> getKeyName()));

            $params = new Registry($tblClone -> get('attribs'));

            $my_attribs = new Registry($data['attribs']);
            $params -> merge($my_attribs);

            $table -> set('attribs', $params -> toString());
        }
        return true;
    }


    public function onInstallerAfterInstaller($package)
    {
        if (!file_exists($package['dir'])) return false;
        $astroidTemplate    =   Helper\Template::isAstroidTemplate($package['dir'] . '/templateDetails.xml');
        if ($astroidTemplate !== false) {
            $xml    =   Helper::getXml($package['dir'] . '/templateDetails.xml');
            if (!$xml || !isset($xml->inheritable)) return false;
            $inheritable = (int) $xml->inheritable;
            if (!$inheritable) {
                $template_name      =   (string) $xml->name;
                $template_parent    =   (string) $xml->parent;
                Helper\Template::prepareChildTemplateDefaults($template_parent, $template_name);
                Helper\Template::uploadTemplateDefaults($template_name);
            }
        }
        return true;
    }

    public function onContentAfterDelete($context, $article): void
    {
        if ($context === 'com_content.article' && isset($article->id)) {
            $templates = Folder::folders(JPATH_SITE . '/media/templates/site');
            foreach ($templates as $template) {
                $article_data_default = Path::clean(JPATH_SITE . '/media/templates/site/' . $template . '/astroid/article_widget_data');
                $article_data_params = Path::clean(JPATH_SITE . '/media/templates/site/' . $template . '/params/article_widget_data');
                if (file_exists($article_data_default)) {
                    $files = Folder::files($article_data_default, '^'. $article->id . '_', false, true);
                    File::delete($files);
                }
                if (file_exists($article_data_params)) {
                    $files = Folder::files($article_data_params, '^'. $article->id . '_', false, true);
                    File::delete($files);
                }
            }
        }
    }

    public function saveArticleElement(): void
    {
        try {
            // Check for request forgeries.
            $this->checkAuth();
            $this->checkAdminAuth();
            $app            = Factory::getApplication();
            $data           = $app->input->post->get('data', '', 'RAW');
            $article_id     = $app->input->post->getInt('article_id', 0);
            $template_name  = Validate::template($app->input->post->get('template', NULL, 'RAW'), true);

            $layout_path    = JPATH_SITE . "/media/templates/site/$template_name/params/article_widget_data/";
            if ($data && $article_id) {
                $json_data      = json_decode($data, true);
                if (is_array($json_data) && !empty($json_data['id'])) {
                    $json_data['id'] = Validate::elementId($json_data['id']);
                    Helper::putContents($layout_path . $article_id . '_' . $json_data['id'] . '.json', $data);
                } else {
                    throw new \Exception('Widget is empty');
                }
            } else {
                throw new \Exception('Data or Article is empty');
            }
            $this->response('Widget ' . $json_data['id'] . ' saved');
        } catch (\Exception $e) {
            $this->errorResponse($e);
        }
    }

    public function removeArticleElementData(): void
    {
        try {
            // Check for request forgeries.
            $this->checkAuth();
            $this->checkAdminAuth();
            $app            = Factory::getApplication();
            $element_id     = Validate::elementId($app->input->post->get('element_id', 0, 'RAW'));
            $article_id     = $app->input->post->getInt('article_id', 0);
            $template_name  = Validate::template($app->input->post->get('template', NULL, 'RAW'), true);
            $source         = Validate::layoutName($app->input->post->get('source', NULL, 'RAW'));
            $layout_path    = JPATH_SITE . "/media/templates/site/$template_name/params/article_widget_data/". $article_id . '_' . $element_id . '.json';
            $astroid_path    = JPATH_SITE . "/media/templates/site/$template_name/astroid/article_widget_data/". $article_id . '_' . $element_id . '.json';
            if (file_exists($layout_path)) {
                File::delete($layout_path);
            }
            if (file_exists($astroid_path)) {
                File::delete($astroid_path);
            }
            $element = Helper::getElement($element_id, null, ['layout_type' => 'article_layouts', 'source' => $source, 'template' => $template_name]);
            $this->response(\json_encode($element));
        } catch (\Exception $e) {
            $this->errorResponse($e);
        }
    }
}
