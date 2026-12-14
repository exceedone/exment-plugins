<?php

namespace App\Plugins\ExmentAssets;

use Exceedone\Exment\Services\Plugin\PluginPageBase;

/**
 * The screens of the asset app: the home, lending and returning, the page of an asset.
 *
 * Exment stops the addresses of the plugin while its feature is off (Feature::APP); the methods
 * ask again, so a site without feature management behaves the same.
 */
class Plugin extends PluginPageBase
{
    /**
     * The app draws its own title (the box with the name of the app): no header of Exment with
     * the name of the plugin in the plugin list and its pencil icon above it.
     */
    public function _showHeader()
    {
        return false;
    }

    /** @var bool the feature and the menu were seen to in this request */
    protected static $registered = false;

    /**
     * Exment builds this class on every boot to read its views, which makes it the place to
     * register the feature and the menu entry.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public function __construct($plugin)
    {
        parent::__construct($plugin);

        // Exment builds this class on every request, and more than once in one on some
        // versions: the feature and the menu are the same each time, so once is enough.
        if (static::$registered) {
            return;
        }
        static::$registered = true;
        try {
            Feature::register($plugin);
        } catch (\Throwable $e) {
            \Log::error('ExmentAssets could not register its feature: ' . $e->getMessage());
        }
        try {
            if (Feature::available() && Feature::on()) {
                // kept between requests (Menu::ensureOnce): no query here
                Menu::ensureOnce($plugin);
            }
        } catch (\Throwable $e) {
            \Log::error('ExmentAssets could not add its menu: ' . $e->getMessage());
        }
    }

    /** The home: the numbers, the late lendings and those due soon, the person's lendings. */
    public function index()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }

        return $this->page(view(Assets::view('home'), [
            'home' => AssetData::home(),
            'links' => $this->links(),
            'canChange' => AssetData::canChange(),
        ]));
    }

    /** Lending and returning: search an asset, lend it; the open lendings, return them. */
    public function lend()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }

        return $this->page(view(Assets::view('lend'), AssetData::lendPage(strval(request()->get('q', ''))) + $this->flash()), Assets::trans('lend.title'));
    }

    /** A lending (a form: back to where it came from). */
    public function postLend()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }
        $request = request();
        $asset = AssetData::findAsset($request->get('asset'));
        $back = $this->back($request->get('back'), isset($asset) ? intval($asset->id) : null);
        if (!isset($asset)) {
            session()->flash('assets_flash_error', Assets::trans('error.not_found'));

            return redirect($back);
        }
        $result = AssetData::lend($asset, [
            'borrower' => $request->get('borrower'),
            'due_date' => $request->get('due_date'),
            'note' => $request->get('note'),
        ]);
        if ($result['ok']) {
            session()->flash('assets_flash', Assets::trans('lend.done'));
        } else {
            session()->flash('assets_flash_error', Assets::trans('error.' . $result['error']));
        }

        return redirect($back);
    }

    /** A return (a form: back to where it came from). */
    public function postReturn($id)
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }
        $lending = AssetData::findLending($id);
        $assetId = isset($lending) ? intval(array_get((array) $lending->value, 'asset')) : null;
        $back = $this->back(request()->get('back'), $assetId);
        if (!isset($lending)) {
            session()->flash('assets_flash_error', Assets::trans('error.not_found'));

            return redirect($back);
        }
        $result = AssetData::giveBack($lending);
        if ($result['ok']) {
            session()->flash('assets_flash', Assets::trans('lend.returned'));
        } else {
            session()->flash('assets_flash_error', Assets::trans('error.' . $result['error']));
        }

        return redirect($back);
    }

    /** The page of an asset: its values, its lendings, its requests; lend or return it. */
    public function asset($id)
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }
        $asset = AssetData::findAsset($id);
        if (!isset($asset)) {
            return response(view(Assets::view('denied'), ['message' => Assets::trans('error.not_found')])->render(), 404);
        }

        return $this->page(view(Assets::view('asset'), AssetData::assetPage($asset) + $this->flash()));
    }

    /** The stocktakes: the list, and a new one. */
    public function stocktakes()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }

        return $this->page(view(Assets::view('stocktakes'), StocktakeData::listPage() + $this->flash()), Assets::trans('stocktake.title'));
    }

    /** A new stocktake (a form: to its page). */
    public function postStocktake()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }
        $request = request();
        $result = StocktakeData::create(['stocktake_name' => $request->get('stocktake_name'), 'stocktake_date' => $request->get('stocktake_date')]);
        if (!$result['ok']) {
            session()->flash('assets_flash_error', Assets::trans('error.' . $result['error']));
            session()->flashInput($request->only(['stocktake_name', 'stocktake_date']));

            return redirect(Assets::url('stocktake'));
        }

        return redirect(Assets::url('stocktake', strval($result['id'])));
    }

    /** The page of a stocktake: read a label or type a number; how far it went; the assets left. */
    public function stocktake($id)
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }
        $stocktake = StocktakeData::find($id);
        if (!isset($stocktake)) {
            return response(view(Assets::view('denied'), ['message' => Assets::trans('error.not_found')])->render(), 404);
        }

        return $this->page(view(Assets::view('stocktake'), StocktakeData::page($stocktake) + $this->flash()), Assets::trans('stocktake.title'));
    }

    /** An asset recorded in a stocktake (a form: back to the stocktake or to the asset). */
    public function postRecord($id)
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }
        $request = request();
        $stocktake = StocktakeData::find($id);
        $assetId = ctype_digit(strval($request->get('asset'))) ? intval($request->get('asset')) : null;
        $back = $request->get('back') === 'asset' && isset($assetId) && isset($stocktake)
            ? Assets::url('asset', strval($assetId))
            : (isset($stocktake) ? Assets::url('stocktake', strval($stocktake->id)) : Assets::url('stocktake'));
        if (!isset($stocktake)) {
            session()->flash('assets_flash_error', Assets::trans('error.not_found'));

            return redirect($back);
        }
        $result = StocktakeData::record($stocktake, [
            'code' => $request->get('code'),
            'asset' => $request->get('asset'),
            'result' => $request->get('result'),
            'location_found' => $request->get('location_found'),
            'note' => $request->get('note'),
        ]);
        if ($result['ok']) {
            $labels = Assets::labels(Assets::T_STOCKTAKE_DETAIL, 'result');
            session()->flash('assets_flash', Assets::trans('stocktake.recorded', ['name' => $result['asset_name'], 'result' => $labels[$result['result']] ?? $result['result']]));
        } else {
            session()->flash('assets_flash_error', Assets::trans('error.' . $result['error']));
        }

        return redirect($back);
    }

    /** The assets not counted yet, recorded as missing (a form: back to the stocktake). */
    public function postRest($id)
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }
        $stocktake = StocktakeData::find($id);
        if (!isset($stocktake)) {
            session()->flash('assets_flash_error', Assets::trans('error.not_found'));

            return redirect(Assets::url('stocktake'));
        }
        $result = StocktakeData::markRestMissing($stocktake);
        if ($result['ok']) {
            session()->flash('assets_flash', Assets::trans('stocktake.rest_done', ['count' => strval($result['count'])]));
        } else {
            session()->flash('assets_flash_error', Assets::trans('error.' . $result['error']));
        }

        return redirect(Assets::url('stocktake', strval($stocktake->id)));
    }

    /** QR labels to print: the assets matching the search, each with the QR code of its page. */
    public function labels()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }

        return $this->page(view(Assets::view('labels'), StocktakeData::labelsPage(strval(request()->get('q', '')))), Assets::trans('labels.title'));
    }

    /** The maintenance date added to the assets (an administrator; a form: back to the home). */
    public function postMaintenance()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }
        $result = Maintenance::ensure();
        if ($result['ok']) {
            session()->flash('assets_flash', Assets::trans('maintenance.added'));
        } else {
            session()->flash('assets_flash_error', Assets::trans('error.' . $result['error']));
        }

        return redirect(Assets::url());
    }

    /** The role groups of the pack given the permission to use the app (an administrator, after a confirmation). */
    public function postAccess()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }
        $result = Access::grant();
        if ($result['ok']) {
            session()->flash('assets_access_flash', Assets::trans('access.done', ['count' => strval($result['count'])]));
        } else {
            session()->flash('assets_access_error', Assets::trans('error.' . $result['error']));
        }

        return redirect(Assets::url());
    }

    /** The answer when the app cannot be used now (off, or no asset pack), else null. */
    protected function stop()
    {
        if (!Feature::on()) {
            return response(view(Assets::view('denied'), ['message' => Assets::trans('denied.off')])->render(), 403);
        }
        if (!Assets::packInstalled()) {
            return $this->page(view(Assets::view('denied'), [
                'message' => Assets::trans('denied.no_pack'),
                'templateUrl' => \Exment::user() !== null && \Exment::user()->isAdministrator() ? admin_url('template') : null,
            ]));
        }

        return null;
    }

    /**
     * Where a form goes back: the lending screen, or the page of the asset (nothing else).
     */
    protected function back($back, ?int $assetId): string
    {
        if ($back === 'asset' && isset($assetId) && $assetId > 0) {
            return Assets::url('asset', strval($assetId));
        }
        if ($back === 'home') {
            return Assets::url();
        }

        return Assets::url('lend');
    }

    /** @return array<string, mixed> */
    protected function flash(): array
    {
        return [
            'flash' => session()->get('assets_flash'),
            'flashError' => session()->get('assets_flash_error'),
        ];
    }

    /** @return array<int, array<string, string>> the tables of the pack the person may see */
    protected function links(): array
    {
        $links = [];
        $tables = [
            Assets::T_ITEM => 'fa-archive', Assets::T_LENDING => 'fa-exchange', Assets::T_REQUEST => 'fa-file-text-o',
            'asset_stocktake' => 'fa-check-square-o',
        ];
        foreach ($tables as $name => $icon) {
            $table = Assets::table($name);
            if (!isset($table) || !$table->hasPermission()) {
                continue;
            }
            $links[] = ['label' => strval($table->table_view_name), 'url' => admin_url('data/' . $name), 'icon' => $icon];
        }

        return $links;
    }

    /**
     * A page of the app, with its name as the title of the page: the tab of the browser shows
     * "<site> | <title>" (it was "<site> |", no title). The app draws its own heading, so the
     * heading of Exment stays out of sight, as before.
     *
     * @param \Illuminate\Contracts\View\View $view
     * @param string|null $title the name of the page, when it is not the home
     * @return mixed
     */
    protected function page($view, ?string $title = null)
    {
        $app = Assets::trans('title');
        if (!isset($title) || $title === '') {
            $title = $app;
        } elseif (mb_strpos($title, $app) === false) {
            $title = $title . ' - ' . $app;
        }
        foreach (['ExmentAdminCore\Admin\Layout\Content', 'Encore\Admin\Layout\Content'] as $class) {
            if (class_exists($class)) {
                $content = new $class();
                $content->row('<style>section.content-header > h1{height:0;overflow:hidden;visibility:hidden}</style>' . $view->render());

                return response($content->header($title));
            }
        }

        return $view;
    }
}
