<?php

namespace App\Plugins\ExmentLine;

use Exceedone\Exment\Services\Plugin\PluginPageBase;

/**
 * The screens of the plugin, packaged as a page plugin (with a list in plugin_type, Exment looks
 * for Plugin{Type}). The work is in Pages; a view comes back inside Exment's page with its title.
 */
class PluginPage extends PluginPageBase
{
    /** @var bool the feature, the routes and the menu were seen to in this request */
    protected static $registered = false;

    /**
     * Exment builds this class on every boot to read its views (ExmentServiceProvider::load), which
     * makes it the place to register the features and the webhook's route.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public function __construct($plugin)
    {
        parent::__construct($plugin);
        if (static::$registered) {
            return;
        }
        static::$registered = true;
        try {
            Feature::register($plugin);
        } catch (\Throwable $e) {
            \Log::error('ExmentLine could not register its features: ' . $e->getMessage());
        }
        try {
            PublicRoutes::register();
        } catch (\Throwable $e) {
            \Log::error('ExmentLine could not add the webhook route: ' . $e->getMessage());
        }
        try {
            if (Feature::available() && Feature::on(Feature::APP)) {
                Menu::ensureOnce($plugin);
            }
        } catch (\Throwable $e) {
            \Log::error('ExmentLine could not add its menu: ' . $e->getMessage());
        }
    }

    /** The plugin draws its own heading. */
    public function _showHeader()
    {
        return false;
    }

    protected function pages(): Pages
    {
        return app(Pages::class);
    }

    /**
     * @param mixed $result
     * @return mixed
     */
    protected function respond($result)
    {
        if (!$result instanceof \Illuminate\Contracts\View\View) {
            return $result;
        }
        $title = Lang::t('menu_title');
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
        return $this->respond($this->pages()->index());
    }

    public function setup()
    {
        return $this->respond($this->pages()->setup());
    }

    public function postSetup()
    {
        return $this->pages()->postSetup();
    }

    public function channels()
    {
        return $this->respond($this->pages()->channels());
    }

    public function channel($id)
    {
        return $this->respond($this->pages()->channel($id));
    }

    public function postChannelSecrets($id)
    {
        return $this->pages()->postChannelSecrets($id);
    }

    public function postChannelTest($id)
    {
        return $this->pages()->postChannelTest($id);
    }

    public function postChannelKey($id)
    {
        return $this->pages()->postChannelKey($id);
    }

    public function friends()
    {
        return $this->respond($this->pages()->friends());
    }

    public function friend($id)
    {
        return $this->respond($this->pages()->friend($id));
    }

    public function postFriendSend($id)
    {
        return $this->pages()->postFriendSend($id);
    }

    public function postFriendOptOut($id)
    {
        return $this->pages()->postFriendOptOut($id);
    }

    public function broadcasts()
    {
        return $this->respond($this->pages()->broadcasts());
    }

    public function broadcast($id)
    {
        return $this->respond($this->pages()->broadcast($id));
    }

    public function postBroadcastTest($id)
    {
        return $this->pages()->postBroadcastTest($id);
    }

    public function postBroadcastSend($id)
    {
        return $this->pages()->postBroadcastSend($id);
    }

    public function postBroadcastCancel($id)
    {
        return $this->pages()->postBroadcastCancel($id);
    }

    public function logs()
    {
        return $this->respond($this->pages()->logs());
    }
}
