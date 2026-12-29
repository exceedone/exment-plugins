<?php

namespace App\Plugins\ExmentSupportDesk;

use Exceedone\Exment\Services\Plugin\PluginPageBase;

/**
 * The agents' screens, packaged as a page plugin.
 *
 * Called PluginPage, not Plugin: with a list in plugin_type, Exment looks for
 * Plugin{Type}. PluginPageController hands over route parameters only, so the
 * request is taken from the container and the work is passed to Desk.
 */
class PluginPage extends PluginPageBase
{
    /**
     * Exment builds this class on every boot to read its views
     * (ExmentServiceProvider::load), which makes it the place to add the
     * routes customers open without logging in. See PublicRoutes.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public function __construct($plugin)
    {
        parent::__construct($plugin);

        QueueCounts::listen();
        // Exment's "?" of the header opens the manual of the plugin
        ManualLink::register($plugin);
        try {
            Feature::register($plugin);
            // while the desk is off (or not for this user), no entry in the left menu
            Feature::hideMenuWhenClosed($plugin);
        } catch (\Throwable $e) {
            \Log::error('ExmentSupportDesk could not register its features: ' . $e->getMessage());
        }
        // the data sync of Exment 7.3: the hosts of monitoring tools into the IT assets
        try {
            AssetSync::register();
        } catch (\Throwable $e) {
            \Log::error('ExmentSupportDesk could not register its sync connectors: ' . $e->getMessage());
        }
        try {
            PublicRoutes::register();
        } catch (\Throwable $e) {
            \Log::error('ExmentSupportDesk could not add its public routes: ' . $e->getMessage());
        }
        // before the setup: the entry in the left menu that leads to it (7.2.1)
        try {
            Schema::ensurePreSetupMenu();
        } catch (\Throwable $e) {
            \Log::error('ExmentSupportDesk could not add its menu before the setup: ' . $e->getMessage());
        }
    }

    /** The desk draws its own header. */
    public function _showHeader()
    {
        return false;
    }

    protected function desk(): Desk
    {
        return app(Desk::class);
    }

    /** The name of a page (a word of v_nav or v_settings), by its view; the others have the name of the app. */
    protected const PAGE_TITLES = [
        'dashboard' => 'v_nav.reports',
        'boxes' => 'v_nav.boxes',
        'problems' => 'v_nav.problems',
        'problem' => 'v_nav.problems',
        'settings' => 'v_settings.settings',
        'manage.lists' => 'manage.title',
        'manage.quote' => 'manage.title',
    ];

    /**
     * A view goes back inside Exment's page, menu and all, with its name as
     * the title of the page: the tab of the browser shows "<site> | <title>"
     * (it was "<site> |", no title). The app draws its own heading, so the
     * heading of Exment stays out of sight, as before. Redirects and JSON
     * pass through.
     *
     * @param mixed $result
     * @return mixed
     */
    protected function respond($result)
    {
        if (!$result instanceof \Illuminate\Contracts\View\View) {
            return $result;
        }
        $app = Lang::t('v_nav.support_desk');
        $parts = explode('::', strval($result->name()));
        $name = strval(end($parts));
        $title = isset(static::PAGE_TITLES[$name]) ? Lang::t(static::PAGE_TITLES[$name]) : '';
        if ($title === '') {
            $title = $app;
        } elseif (mb_strpos($title, $app) === false) {
            $title = $title . ' - ' . $app;
        }
        foreach (['ExmentAdminCore\Admin\Layout\Content', 'Encore\Admin\Layout\Content'] as $class) {
            if (class_exists($class)) {
                $content = new $class();
                $content->row('<style>section.content-header > h1{height:0;overflow:hidden;visibility:hidden}</style>' . $result->render());

                return response($content->header($title));
            }
        }

        return $result;
    }

    public function index()
    {
        if ($closed = $this->deskClosed()) {
            return $closed;
        }

        return $this->respond($this->desk()->index(request()));
    }

    /**
     * The first page while the desk is off in Exment's feature management, or
     * the user may not use it: Exment does not stop this page (Feature::register),
     * so it says why here, instead of a 404. A system administrator gets the
     * link to feature management; anyone else is asked to tell an administrator.
     * 403, as the plugin's other "you cannot use this screen". A request that
     * wants JSON (not a page) gets Exment's own answer (404 or 403, JSON).
     *
     * @return mixed null: the desk is open for this user
     */
    protected function deskClosed()
    {
        if (Feature::allowed(Feature::DESK)) {
            return null;
        }
        $request = request();
        $core = Feature::CORE;
        if (!$request->headers->has('X-PJAX') && ($request->ajax() || $request->expectsJson()) && method_exists($core, 'deny')) {
            return $core::deny(Feature::DESK, $request);
        }
        $off = !Feature::on(Feature::DESK);
        $admin = Desk::isAdmin();
        $response = $this->respond(view(Its::view('feature_off'), [
            'admin' => $admin,
            'featureUrl' => $off && $admin ? Feature::manageUrl() : null,
        ]));
        if ($response instanceof \Symfony\Component\HttpFoundation\Response) {
            $response->setStatusCode(403);

            return $response;
        }

        return response($response, 403);
    }

    public function setup()
    {
        return $this->respond($this->desk()->setup());
    }

    public function postSetup()
    {
        return $this->desk()->postSetup(request());
    }

    public function settings()
    {
        return $this->respond($this->desk()->settings());
    }

    public function postSettings()
    {
        return $this->desk()->postSettings(request());
    }

    public function postChatTest()
    {
        return $this->desk()->postChatTest(request());
    }

    public function postPmIssue($id)
    {
        return $this->desk()->postPmIssue(request(), $id);
    }

    public function postAiReply($id)
    {
        return $this->desk()->postAiReply(request(), $id);
    }

    public function postCallLink($id)
    {
        return $this->desk()->postCallLink(request(), $id);
    }

    public function postCallSignal($id)
    {
        return $this->desk()->postCallSignal(request(), $id);
    }

    public function apiCallSignals($id)
    {
        return $this->desk()->apiCallSignals(request(), $id);
    }

    public function postCallEnd($id)
    {
        return $this->desk()->postCallEnd(request(), $id);
    }

    public function postQuote($id)
    {
        return $this->desk()->postQuote(request(), $id);
    }

    public function apiPmProjects()
    {
        return $this->desk()->apiPmProjects();
    }

    public function postMailTest()
    {
        return $this->desk()->postMailTest(request());
    }

    public function postFetchNow()
    {
        return $this->desk()->postFetchNow(request());
    }

    public function postIntakeKey()
    {
        return $this->desk()->postIntakeKey(request());
    }

    public function postIntakeSource()
    {
        return $this->desk()->postIntakeSource(request());
    }

    public function postIntakeSourceUpdate($id)
    {
        return $this->desk()->postIntakeSourceUpdate(request(), $id);
    }

    public function postAlertSharedKey()
    {
        return $this->desk()->postAlertSharedKey(request());
    }

    public function postCatalogTemplates()
    {
        return $this->desk()->postCatalogTemplates(request());
    }

    public function approval($id)
    {
        return $this->desk()->approval(request(), $id);
    }

    public function postApproval($id)
    {
        return $this->desk()->postApproval(request(), $id);
    }

    // the 受付箱 and their website forms
    public function boxes()
    {
        return $this->respond($this->desk()->boxes());
    }

    public function postBoxWebForm($id)
    {
        return $this->desk()->postBoxWebForm(request(), $id);
    }

    public function problems()
    {
        return $this->desk()->problems(request());
    }

    public function problem($id)
    {
        return $this->desk()->problem(request(), $id);
    }

    public function postProblem($id)
    {
        return $this->desk()->postProblem(request(), $id);
    }

    public function postTicketProblem($id)
    {
        return $this->desk()->postTicketProblem(request(), $id);
    }

    public function dashboard()
    {
        return $this->respond($this->desk()->dashboard(request()));
    }

    public function reportCsv()
    {
        return $this->desk()->reportCsv(request());
    }

    public function newTicket()
    {
        return $this->respond($this->desk()->newTicket(request()));
    }

    public function postNewTicket()
    {
        return $this->desk()->postNewTicket(request());
    }

    public function apiList()
    {
        return $this->desk()->apiList(request());
    }

    public function apiTicket($id)
    {
        return $this->desk()->apiTicket(request(), $id);
    }

    public function knowledgeSearch()
    {
        return $this->desk()->knowledgeSearch(request());
    }

    public function myTickets()
    {
        return $this->respond($this->desk()->myTickets(request()));
    }

    public function postBulk()
    {
        return $this->desk()->postBulk(request());
    }

    public function ticket($id)
    {
        return $this->respond($this->desk()->ticket(request(), $id));
    }

    public function postReply($id)
    {
        return $this->desk()->postReply(request(), $id);
    }

    public function postUpdate($id)
    {
        return $this->desk()->postUpdate(request(), $id);
    }

    public function postShare($id)
    {
        return $this->desk()->postShare(request(), $id);
    }

    public function postToKnowledge($id)
    {
        return $this->desk()->postToKnowledge(request(), $id);
    }

    public function postMerge($id)
    {
        return $this->desk()->postMerge(request(), $id);
    }

    // the management pages (Portal\Manage)
    protected function manager(): Portal\Manage
    {
        return app(Portal\Manage::class);
    }

    public function manage()
    {
        return $this->respond($this->manager()->lists(request()));
    }

    public function manageQuote($id)
    {
        return $this->respond($this->manager()->quote($id));
    }

    public function postManageQuote($id)
    {
        return $this->manager()->postQuoteSave(request(), $id);
    }

    public function postManageQuoteDoc($id)
    {
        return $this->manager()->postQuoteDoc(request(), $id);
    }

    public function postManageQuoteOrdered($id)
    {
        return $this->manager()->postQuoteOrdered(request(), $id);
    }

    public function manageQuotePdf($id, $doc)
    {
        return $this->manager()->pdf(Its::T_QUOTE, $id, strval($doc));
    }

    public function postManageQuoteSend($id, $doc)
    {
        return $this->manager()->postSend(Its::T_QUOTE, $id, strval($doc));
    }

    public function manageLicensePdf($id)
    {
        return $this->manager()->pdf(Its::T_LICENSE, $id, Portal\Documents::LICENSE);
    }

    public function postManageLicenseSend($id)
    {
        return $this->manager()->postSend(Its::T_LICENSE, $id, Portal\Documents::LICENSE);
    }

    public function postManageLicenseIssue($id)
    {
        return $this->manager()->postLicenseIssue($id);
    }

    public function postManageImport()
    {
        return $this->manager()->postImport(request());
    }

    public function postLock($id)
    {
        return $this->desk()->postLock(request(), $id);
    }
}
