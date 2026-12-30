<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2024 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 * DO NOT MODIFY THIS FILE DIRECTLY AS IT WILL BE OVERWRITTEN IN THE NEXT UPDATE
 * You can easily override all files under /astroid/ folder.
 * Just copy the file to JROOT/media/templates/site/{YOUR_TEMPLATE_NAME}/astroid/elements/module_position/module_position.php folder to create and override
 */

// No direct access.
defined('_JEXEC') or die;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\Utilities\IpHelper;
use Astroid\Helper;
use Astroid\Helper\Style;
use Astroid\Framework;
$mainframe      =   Factory::getApplication();
$asformbuilder  =   $mainframe->input->post->get('as-form-builder-', array(), 'RAW');
$unqid          =   $mainframe->input->post->get('form_id', '', 'string');
$source         =   $mainframe->input->post->get('source', '', 'string');
$template_id    =   $mainframe->input->post->get('astroid_template_id', '', 'ALNUM');
$template       =   Framework::getTemplate(intval($template_id));
$layout_type    =   $mainframe->input->post->get('layout_type', 'template', 'string');
// Only known layout types and plain layout names can be used to look up the form.
if (!in_array($layout_type, ['template', 'main_layouts', 'layouts', 'article_layouts', 'module_layouts'], true)) {
    $layout_type = 'template';
}
if (!preg_match('/^[A-Za-z0-9_\-]*$/', $source) || strlen($source) > 191) {
    $source = '';
}
$article_id     =   0;
$options = ['source' => $source, 'template' => $template->template, 'layout_type' => $layout_type];
if ($layout_type == 'article_layouts') {
    $article_id     =   $mainframe->input->post->get('id', 0, 'int');
    $options['article_id'] = $article_id;
}
if ($layout_type == 'module_layouts') {
    $module_id     =   $mainframe->input->post->get('module_id', 0, 'int');
    $options['module_id'] = $module_id;
}
$element        =   Helper::getElement($unqid, '', $options);
header('Content-Type: application/json');
$return = array();
$captchaContext = '';
try {
    // At most this many submissions from one IP address in ten minutes, whatever the form.
    $submitLimit    =   10;
    $submitWindow   =   600;
    $limitCache     =   Factory::getContainer()->get(CacheControllerFactoryInterface::class)->createCacheController('output', ['defaultgroup' => 'astroid_formbuilder', 'caching' => true, 'lifetime' => (int) ceil($submitWindow / 60)]);
    $limitKey       =   hash('sha256', 'astroid.formbuilder.' . IpHelper::getIp());
    $now            =   time();
    $submitTimes    =   array_values(array_filter((array) $limitCache->get($limitKey), function ($time) use ($now, $submitWindow) {
        return is_int($time) && $time > $now - $submitWindow;
    }));
    if (count($submitTimes) >= $submitLimit) {
        throw new \Exception(Text::_('ASTROID_AJAX_ERROR_TOO_MANY_REQUESTS'), 429);
    }
    $submitTimes[]  =   $now;
    $limitCache->store($submitTimes, $limitKey);

    if (empty($asformbuilder)) {
        throw new \Exception(Text::_('ASTROID_AJAX_ERROR_INVALID_FORM_DATA'));
    }
    if (empty($element)) {
        throw new \Exception(Text::_('ASTROID_AJAX_ERROR_INVALID_FORM_ID'));
    }
    $params         =   $element['params'];
    // A hidden field people do not see: a bot that fills it in is told the form was sent, and nothing is sent.
    if (trim((string) $mainframe->input->post->get('as_fb_hp_check', '', 'STRING')) !== '') {
        echo \json_encode(['status' => 'success', 'message' => $params->get('form_submit_success', Text::_('ASTROID_FORMBUILDER_SENT_SUCCESSFULLY')), 'code' => 200]);
        return;
    }
    $mail           =   Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
    $message        =   $params->get('email_body', '');
    $email_headers  =   $params->get('email_headers', '');

    $pluginParams   =   Helper::getPluginParams('captcha', 'astroidcaptcha');

    foreach ($asformbuilder as $field => $value) {
        if (is_array($value)) {
            $value = implode(', ', $value);
        }
        $message        =   str_replace('{{'.$field.'}}', htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'), $message);
        $header_value   =   preg_replace('/[\r\n]+/', '', (string) $value);
        $email_headers  =   str_replace('{{'.$field.'}}', $header_value, $email_headers);
    }
    // A checkbox group with nothing ticked is not posted at all: blank the placeholders of the form's own fields.
    $unsentFields   =   [];
    foreach ((array) json_decode((string) $params->get('form_elements', '')) as $formElement) {
        $formField  =   Style::getSubFormParams($formElement->params ?? null);
        $fieldName  =   $formField['field_name'] ?? '';
        if ($fieldName !== '' && !array_key_exists($fieldName, $asformbuilder)) {
            $unsentFields[$fieldName]   =   '';
            $message        =   str_replace('{{'.$fieldName.'}}', '', $message);
            $email_headers  =   str_replace('{{'.$fieldName.'}}', '', $email_headers);
        }
    }
    $replyToMail = $replyToName = '';
    if (intval($params->get('enable_captcha', 0))) {
        $captcha_type   =   $pluginParams->get('captcha_type', 'default');
        $invalidCaptchaMessage = Text::_('ASTROID_AJAX_ERROR_INVALID_CAPTCHA');
        if ($captcha_type == 'recaptcha') {
            $gcaptcha   =   $mainframe->input->post->get('g-recaptcha-response');
            if (empty($gcaptcha) || !Helper\Captcha::verifyGoogleCaptcha($gcaptcha)) {
                throw new \Exception($invalidCaptchaMessage);
            }
        } elseif ($captcha_type == 'turnstile') {
            $token      =   $mainframe->input->post->get('cf-turnstile-response');
            if (empty($token) || !Helper\Captcha::verifyCloudFlareTurnstile($token)) {
                throw new \Exception($invalidCaptchaMessage);
            }
        } else {
            $captchaContext = 'as-formbuilder-captcha-' . $source . '-' . $unqid;
            if (!Helper\Captcha::getCaptcha($captchaContext)) {
                throw new \Exception($invalidCaptchaMessage);
            }
        }
    }
    //get sender UP
    $senderip       = IpHelper::getIp();
    // Subject Structure
    $config         = Factory::getApplication()->getConfig();
    $site_name 	    = $config->get( 'sitename', '' );
    $mail_subject   = $params->get('email_subject', '');
    $mail_subject   = preg_replace_callback('/\{\{(\S+?)\}\}/siU', function ($matches) use (&$asformbuilder, &$site_name, &$unsentFields) {
        if (isset($asformbuilder[$matches[1]])) {
            return $asformbuilder[$matches[1]];
        } elseif ($matches[1] == 'site-name') {
            return $site_name;
        } elseif (isset($unsentFields[$matches[1]])) {
            return '';
        }
        return $matches[0];
    }, $mail_subject);
    // Message structure
    $mail_body =  $message;
    $mail_body .= '<p><strong>' . Text::_('ASTROID_FORMBUILDER_SENDER_IP'). '</strong>: ' . htmlspecialchars((string) $senderip, ENT_QUOTES, 'UTF-8') .'</p>';

    $sender = array( $config->get( 'mailfrom' ), $config->get( 'fromname' ) );
    $recipient = $config->get( 'mailfrom' );

    // $sender = array( $email, $name );

    $from_email =   $params->get('from_email', '');
    if (!empty($from_email)) {
        $sender = array($from_email, $from_email);
        $mail->addReplyTo($from_email, $from_email);
    }

    $recipient =   $params->get('recipient', '');


    if (!empty($email_headers)) {
        $additional_header_ajax = explode("\n", $email_headers);
        foreach ($additional_header_ajax as $_header)
        {
            $_header = explode(':', $_header);
            if (count($_header) > 0)
            {
                if (strtolower($_header[0]) == 'reply-to')
                {
                    $replyToMail =  isset($_header[1]) ?  trim($_header[1]) : '';
                }
                if (strtolower($_header[0])  == 'reply-name')
                {
                    $replyToName =  isset($_header[1]) ?  trim($_header[1]) : '';
                }
                if (strtolower($_header[0]) == 'cc' && isset($_header[1]))
                {
                    $cc = trim($_header[1]);
                    if ($cc !== '' && !filter_var($cc, FILTER_VALIDATE_EMAIL)) {
                        throw new \InvalidArgumentException('Invalid email address in form headers.');
                    }
                    if ($cc !== '') {
                        $mail->addCc($cc);
                    }
                }
                if (strtolower($_header[0]) == 'bcc' && isset($_header[1]))
                {
                    $bcc = trim($_header[1]);
                    if ($bcc !== '' && !filter_var($bcc, FILTER_VALIDATE_EMAIL)) {
                        throw new \InvalidArgumentException('Invalid email address in form headers.');
                    }
                    if ($bcc !== '') {
                        $mail->addBcc($bcc);
                    }
                }
            }
        }
        if (!empty($replyToMail)) {
            if (!filter_var($replyToMail, FILTER_VALIDATE_EMAIL)) {
                throw new \InvalidArgumentException('Invalid reply-to email address in form headers.');
            }
            if (!empty($replyToName)) {
                $mail->addReplyTo($replyToMail, $replyToName);
            } else {
                $mail->addReplyTo($replyToMail);
            }
        }
    }

    $mail->setSender($sender);
    $mail->addRecipient($recipient);
    $mail->setSubject($mail_subject);
    $mail->isHTML(true);
    $mail->Encoding = 'base64';
    $mail->setBody($mail_body);

    $message_success    =   $params->get('form_submit_success', Text::_('ASTROID_FORMBUILDER_SENT_SUCCESSFULLY'));
    $message_failed     =   $params->get('form_submit_failed', Text::_('ASTROID_FORMBUILDER_SENT_MAIL_FAILED'));

    try {
        $sent = $mail->Send();
    } catch (\Throwable $mailError) {
        // Mail errors can contain SMTP or server details: log them and show the form's failure message instead.
        \Joomla\CMS\Log\Log::add(get_class($mailError) . ': ' . $mailError->getMessage(), \Joomla\CMS\Log\Log::ERROR, 'astroid');
        $sent = false;
    }
    if ($sent) {
        $return["status"]   =   'success';
        $return["message"]  =   $message_success;
        $return["code"]     =   200;
        if ($params->get('enable_redirect', 0) && !empty($params->get('redirect_url', ''))) {
            $redirect = Helper::safeUrl($params->get('redirect_url', ''));
            // A page of the site that was picked in the settings: its address as the visitor sees it.
            $return["redirect"] = str_starts_with($redirect, 'index.php?') ? Route::_($redirect, false) : $redirect;
        }
    } else {
        throw new \Exception($message_failed);
    }
} catch (\Exception $e) {
    $return["status"] = "error";
    $return["code"] = $e->getCode();
    $return["message"] = $e->getMessage();
}
// The math captcha is single-use: send a new challenge back to the form.
if ($captchaContext !== '') {
    $return["captcha"] = Helper\Captcha::loadCaptcha($captchaContext);
}
echo \json_encode($return);