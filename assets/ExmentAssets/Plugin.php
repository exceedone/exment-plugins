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
     * Exment builds this class on every boot to read its views, which makes it the place to
     * register the feature and the menu entry.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public function __construct($plugin)
    {
        parent::__construct($plugin);

        try {
            Feature::register($plugin);
        } catch (\Throwable $e) {
            \Log::error('ExmentAssets could not register its feature: ' . $e->getMessage());
        }
        try {
            if (Feature::available() && Feature::on()) {
                Menu::ensure();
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

        return view(Assets::view('home'), [
            'home' => AssetData::home(),
            'links' => $this->links(),
            'canChange' => AssetData::canChange(),
        ]);
    }

    /** Lending and returning: search an asset, lend it; the open lendings, return them. */
    public function lend()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }

        return view(Assets::view('lend'), AssetData::lendPage(strval(request()->get('q', ''))) + $this->flash());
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

        return view(Assets::view('asset'), AssetData::assetPage($asset) + $this->flash());
    }

    /** The answer when the app cannot be used now (off, or no asset pack), else null. */
    protected function stop()
    {
        if (!Feature::on()) {
            return response(view(Assets::view('denied'), ['message' => Assets::trans('denied.off')])->render(), 403);
        }
        if (!Assets::packInstalled()) {
            return view(Assets::view('denied'), [
                'message' => Assets::trans('denied.no_pack'),
                'templateUrl' => \Exment::user() !== null && \Exment::user()->isAdministrator() ? admin_url('template') : null,
            ]);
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
}
