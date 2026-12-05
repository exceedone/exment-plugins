<?php

namespace App\Plugins\ExmentGroupware;

use App\Plugins\ExmentGroupware\Chat\ChatCall;
use App\Plugins\ExmentGroupware\Mail\OAuth;
use Exceedone\Exment\Services\Plugin\PluginBase;

if (!class_exists('App\\Plugins\\ExmentGroupware\\GwText', false)) {
    require_once __DIR__ . '/GwText.php';
}

/**
 * The plugin's settings on Exment's plugin management screen: the OAuth clients of the web mail and of the calendar,
 * the servers the mail may reach, the call's STUN / TURN, ibisOffice's place.
 *
 * A plugin whose plugin_type is a list (page, batch) has its settings class by the fixed name
 * "PluginSetting" (PluginType::getPluginClassShortName with as_setting): the form that was in
 * Plugin.php, unchanged. The values are the plugin's options as before (getCustomOption).
 */
class PluginSetting
{
    use PluginBase;

    /**
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public function __construct($plugin)
    {
        $this->plugin = $plugin;
    }

    /**
     * A method, not the property: a class property whose default differs from PluginBase's is a
     * fatal composition error on PHP 8.3 (as ExmentPM's PluginSetting says).
     *
     * @return bool
     */
    public function useCustomOption()
    {
        return true;
    }

    /**
     * @param \ExmentAdminCore\Admin\Form $form
     * @return void
     */
    public function setCustomOptionForm(&$form)
    {
        $redirect = (new OAuth($this->plugin))->redirectUri();
        $form->exmheader(GwText::get('setting.h_ms'))->hr();
        $form->description(GwText::get('setting.ms_help', ['uri' => '<code>' . e($redirect) . '</code>']))->escape(false);
        $form->text('ms_client_id', GwText::get('setting.app_client_id'));
        // kept encrypted and never shown again (SecretField, SecretOption)
        $form->pushField(new SecretField('ms_client_secret', [GwText::get('setting.client_secret')]));
        $form->text('ms_tenant', GwText::get('setting.tenant'))->help(GwText::get('setting.tenant_help'));
        $form->exmheader(GwText::get('setting.h_google'))->hr();
        $form->description(GwText::get('setting.google_help', ['uri' => '<code>' . e($redirect) . '</code>']))->escape(false);
        $form->text('google_client_id', GwText::get('setting.client_id'));
        $form->pushField(new SecretField('google_client_secret', [GwText::get('setting.client_secret')]));
        $form->exmheader(GwText::get('setting.h_targets'))->hr();
        $form->switchbool('mail_allow_private', GwText::get('setting.mail_private'))
            ->default(0)
            ->help(GwText::get('setting.mail_private_help'));
        $form->exmheader(GwText::get('setting.h_call'))->hr();
        $form->textarea('call_ice', GwText::get('setting.ice'))->rows(3)
            ->help(GwText::get('setting.ice_help'));
        // a server outside this site: what the browsers tell it, and what a firewall must let through
        $outside = ChatCall::outsideNoticeHtml(ChatCall::outsideSummary($this->plugin->getCustomOption('call_ice')), 'alert alert-warning');
        if ($outside !== '') {
            $form->description($outside)->escape(false);
        }
        $form->exmheader(GwText::get('setting.h_cal'))->hr();
        $form->select('cal_resource_clash', GwText::get('setting.clash'))->options(['warn' => GwText::get('setting.clash_warn'), 'block' => GwText::get('setting.clash_block')])->default('warn')
            ->help(GwText::get('setting.clash_help'));
        $form->switchbool('calendar_allow_private', GwText::get('setting.cal_private'))
            ->default(0)
            ->help(GwText::get('setting.cal_private_help'));
        // Google and Microsoft calendars, read only: the site's own app, its secret
        // kept encrypted and never shown again, as the web mail's (SecretField, SecretOption)
        $calRedirect = $this->plugin->getFullUrl('cal', 'oauth', 'callback');
        $form->exmheader(GwText::get('setting.h_cal_google'))->hr();
        $form->description(GwText::get('setting.cal_google_help', ['uri' => '<code>' . e($calRedirect) . '</code>']))->escape(false);
        $form->text('cal_google_client_id', GwText::get('setting.client_id'));
        $form->pushField(new SecretField('cal_google_client_secret', [GwText::get('setting.client_secret')]));
        $form->exmheader(GwText::get('setting.h_cal_ms'))->hr();
        $form->description(GwText::get('setting.cal_ms_help', ['uri' => '<code>' . e($calRedirect) . '</code>']))->escape(false);
        $form->text('cal_ms_client_id', GwText::get('setting.app_client_id'));
        $form->pushField(new SecretField('cal_ms_client_secret', [GwText::get('setting.client_secret')]));
        $form->text('cal_ms_tenant', GwText::get('setting.tenant'))->help(GwText::get('setting.tenant_help'));
        $form->exmheader('Office')->hr();
        $form->url('ibisoffice_url', GwText::get('setting.office_url'))
            ->help(GwText::get('setting.office_url_help', ['version' => IbisOffice::VERSION]));
    }
}
