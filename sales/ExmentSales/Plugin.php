<?php

namespace App\Plugins\ExmentSales;

use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Services\Plugin\PluginPageBase;

/**
 * The screens of the documents of the sales pack: a document written on the left and drawn on
 * the right as it is written (the preview of Exment's document layouts), the lines with their
 * amounts and the totals by tax rate computed on the spot, the same as Exment computes them when
 * it is saved.
 *
 * One type (page): Exment loads this class, named Plugin.
 */
class Plugin extends PluginPageBase
{
    /** @var bool the feature and the menu were seen to in this request */
    protected static $registered = false;

    /**
     * Exment builds this class on every request (to read its views), more than once on some
     * versions: the place to register the feature and the menu entry, once.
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
            Feature::keepOn($plugin);
        } catch (\Throwable $e) {
            \Log::error('ExmentSales could not register its feature: ' . $e->getMessage());
        }
        try {
            if (Feature::available() && Feature::on()) {
                // kept between requests (Menu::ensureOnce): no query here
                Menu::ensureOnce($plugin);
            }
        } catch (\Throwable $e) {
            \Log::error('ExmentSales could not add its menu: ' . $e->getMessage());
        }
    }

    /**
     * The title of the page in the language of the user (the name kept is in one language), set on
     * the plugin of this request and not saved. Called by the pages, once Exment has loaded the
     * words of the plugin (not in the constructor: the words would be read too early).
     */
    protected function title(): void
    {
        if (isset($this->plugin) && is_object($this->plugin)) {
            $this->plugin->plugin_view_name = Sales::trans('plugin_name');
        }
    }

    /** The documents: what the user may make, and the last ones of each kind. */
    public function index()
    {
        $this->title();
        $kinds = [];
        foreach (Sales::KINDS as $key => $kind) {
            if (!Editor::ready($kind)) {
                continue;
            }
            $table = Editor::table($kind['table']);
            $recent = [];
            foreach ($table->getValueModel()->query()->orderByDesc('id')->limit(5)->get() as $value) {
                $recent[] = [
                    'id' => $value->id,
                    'number' => strval(array_get(EncryptedText::of($value), $kind['number']) ?? ''),
                    'subject' => $kind['subject'] !== null ? strval(array_get(EncryptedText::of($value), $kind['subject']) ?? '') : '',
                    'customer' => $value->getValue('customer') instanceof CustomValue ? strval($value->getValue('customer')->getLabel()) : '',
                ];
            }
            $kinds[$key] = ['label' => strval($table->table_view_name), 'mayCreate' => Editor::mayCreate($kind), 'recent' => $recent];
        }

        return view(Sales::view('index'), ['kinds' => $kinds]);
    }

    /**
     * @param string $kind
     */
    public function create($kind)
    {
        $this->title();
        $definition = Sales::kind(strval($kind));
        if ($definition === null || !Editor::ready($definition)) {
            return $this->denied(Sales::trans('denied.no_pack'), 404);
        }
        if (!Editor::mayCreate($definition)) {
            return $this->denied(Sales::trans('denied.create'));
        }

        return $this->editor(strval($kind), $definition, null);
    }

    /**
     * @param string $kind
     * @param mixed $id
     */
    public function edit($kind, $id)
    {
        $this->title();
        $definition = Sales::kind(strval($kind));
        if ($definition === null || !Editor::ready($definition)) {
            return $this->denied(Sales::trans('denied.no_pack'), 404);
        }
        $value = Editor::find($definition, $id);
        if (!isset($value)) {
            return $this->denied(Sales::trans('denied.edit'), 404);
        }

        return $this->editor(strval($kind), $definition, $value);
    }

    /**
     * @param string $kind
     */
    public function store($kind)
    {
        $definition = Sales::kind(strval($kind));
        if ($definition === null || !Editor::ready($definition) || !Editor::mayCreate($definition)) {
            return $this->denied(Sales::trans('denied.create'));
        }

        return $this->save(strval($kind), $definition, null);
    }

    /**
     * @param string $kind
     * @param mixed $id
     */
    public function update($kind, $id)
    {
        $definition = Sales::kind(strval($kind));
        $value = $definition !== null && Editor::ready($definition) ? Editor::find($definition, $id) : null;
        if (!isset($value)) {
            return $this->denied(Sales::trans('denied.edit'), 404);
        }

        return $this->save(strval($kind), $definition, $value);
    }

    /**
     * @param array<string, mixed> $definition
     */
    protected function save(string $kind, array $definition, ?CustomValue $value)
    {
        $request = request();
        $data = Sales::clean($definition, $request->input('header'), $request->input('lines'));
        try {
            $saved = Editor::save($definition, $value, $data);
        } catch (\Throwable $e) {
            \Log::warning('ExmentSales: a document was not saved: ' . $e->getMessage());
            admin_toastr(Sales::trans('editor.not_saved'), 'error');

            return back()->withInput();
        }
        // a text with a masked value in it is not saved: the person enters it whole
        if (count($refused = EncryptedText::refused()) > 0) {
            admin_toastr(Sales::trans('editor.enter_whole', ['names' => implode(', ', $refused)]), 'warning');

            return redirect(Sales::url('edit', $kind, strval($saved->id)));
        }

        // 保存して請求書も作る
        if ($request->input('then') === 'invoice' && in_array('invoice', $definition['to'], true)) {
            if (!Editor::mayCreate(Sales::KINDS['invoice'])) {
                admin_toastr(Sales::trans('denied.create'), 'error');

                return redirect(Sales::url('edit', $kind, strval($saved->id)));
            }
            $invoice = Editor::invoiceFrom($definition, $saved);
            admin_toastr(Sales::trans('editor.invoice_made'));

            return redirect(Sales::url('edit', 'invoice', strval($invoice->id)));
        }

        admin_toastr(Sales::trans('editor.saved'));

        return redirect(Sales::url('edit', $kind, strval($saved->id)));
    }

    /**
     * The list of the documents of a kind: narrowed by the state, the period and the customer,
     * the totals, many at once (PDF, send), delivery notes into one invoice.
     *
     * @param string $kind
     */
    public function list($kind)
    {
        $this->title();
        $definition = Sales::kind(strval($kind));
        if ($definition === null || !Editor::ready($definition)) {
            return $this->denied(Sales::trans('denied.no_pack'), 404);
        }
        $filters = Listing::filters(request()->query());
        $result = Listing::narrow(Actions::rows(strval($kind), $definition, $filters), $filters['state']);

        return view(Sales::view('list'), [
            'kind' => strval($kind),
            'definition' => $definition,
            'title' => strval(Editor::table($definition['table'])->table_view_name),
            'filters' => $filters,
            'result' => $result,
            'customers' => Editor::customers($filters['customer']),
            'mayCreate' => Editor::mayCreate($definition),
            'canSend' => Actions::deliveriesUsable(),
            'canPdf' => Editor::layout($definition) !== null,
            'canMerge' => $kind === 'delivery' && Editor::mayCreate(Sales::KINDS['invoice']),
            'hasStatus' => in_array($kind, ['order', 'delivery', 'invoice'], true),
        ]);
    }

    /** The customers of a name (JSON), for the select of the customer when there are many. */
    public function customers()
    {
        $words = request()->query('q', '');

        return response()->json(Editor::findCustomers(is_string($words) ? $words : ''));
    }

    /** The items of a code or a name (JSON), for the item of a line. */
    public function items()
    {
        $words = request()->query('q', '');

        return response()->json(Editor::findItems(is_string($words) ? $words : ''));
    }

    /**
     * Many documents of the list at once: their PDFs in one zip, or sent by mail.
     *
     * @param string $kind
     */
    public function bulk($kind)
    {
        $definition = Sales::kind(strval($kind));
        if ($definition === null || !Editor::ready($definition)) {
            return $this->denied(Sales::trans('denied.no_pack'), 404);
        }
        $values = Actions::chosen($definition, request()->input('ids', []));
        $back = Sales::url('list', strval($kind));
        if (count($values) === 0) {
            admin_toastr(Sales::trans('list.none_chosen'), 'error');
            return redirect($back);
        }
        if (request()->input('action') === 'send') {
            if (!Actions::deliveriesUsable()) {
                return $this->denied(Sales::trans('denied.no_send'), 404);
            }
            $result = Actions::send($definition, $values);
            admin_toastr(Sales::trans('list.sent', ['count' => $result['sent']]) . (count($result['skipped']) > 0
                ? ' ' . Sales::trans('list.skipped', ['items' => implode('、', $result['skipped'])]) : ''), count($result['skipped']) > 0 ? 'warning' : 'success');
            return redirect($back);
        }
        $zip = Actions::zip($definition, $values);
        if (!isset($zip)) {
            admin_toastr(Sales::trans('list.no_pdf'), 'error');
            return redirect($back);
        }

        return response()->download($zip, $kind . '_' . date('Ymd_His') . '.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend(true);
    }

    /**
     * Delivery notes of one customer into one invoice (a draft, opened to check).
     */
    public function merge()
    {
        $values = Actions::chosen(Sales::KINDS['delivery'], request()->input('ids', []));
        $result = Actions::merge($values);
        if (!$result instanceof CustomValue) {
            admin_toastr(Sales::trans(is_string($result) ? $result : 'merge.two', ['max' => Merge::MAX]), 'error');
            return redirect(Sales::url('list', 'delivery'));
        }
        admin_toastr(Sales::trans('merge.done', ['count' => count($values)]));

        return redirect(Sales::url('edit', 'invoice', strval($result->id)));
    }

    /**
     * A document copied into the next one (a copy of the sales pack, Exment 7.3.1).
     *
     * @param string $kind
     * @param mixed $id
     * @param string $suuid
     */
    public function convert($kind, $id, $suuid)
    {
        $definition = Sales::kind(strval($kind));
        $value = $definition !== null && Editor::ready($definition) ? Editor::find($definition, $id) : null;
        if (!isset($value)) {
            return $this->denied(Sales::trans('denied.edit'), 404);
        }
        $made = Actions::convert($value, strval($suuid));
        if (!isset($made)) {
            admin_toastr(Sales::trans('convert.failed'), 'error');
            return redirect(Sales::url('edit', strval($kind), strval($value->id)));
        }
        $to = array_search($made->custom_table->table_name, array_column(Sales::KINDS, 'table', null), true);
        $keys = array_keys(Sales::KINDS);
        admin_toastr(Sales::trans('convert.done'));
        if ($to === false) {
            return redirect($made->getUrl());
        }

        return redirect(Sales::url('edit', $keys[$to], strval($made->id)));
    }

    /**
     * A monthly schedule from an invoice (Exment 7.3.1), stopped until the person checks it.
     *
     * @param mixed $id
     */
    public function schedule($id)
    {
        $value = Editor::find(Sales::KINDS['invoice'], $id);
        if (!isset($value) || !Actions::schedulesUsable()) {
            return $this->denied(Sales::trans('denied.edit'), 404);
        }
        $schedule = Actions::scheduleFrom($value);
        if (!isset($schedule)) {
            return $this->denied(Sales::trans('denied.create'));
        }
        admin_toastr(Sales::trans('schedule.made'));

        return redirect(admin_urls('data', 'sales_invoice_schedule', $schedule->id, 'edit'));
    }

    /**
     * @param array<string, mixed> $definition
     */
    protected function editor(string $kind, array $definition, ?CustomValue $value)
    {
        $table = Editor::table($definition['table']);
        $layout = Editor::layout($definition);
        $values = Editor::formValues($definition, $value);

        return view(Sales::view('editor'), [
            'kind' => $kind,
            'definition' => $definition,
            'title' => strval($table->table_view_name),
            'value' => $value,
            'values' => $values,
            'customers' => Editor::customers($values['header']['customer'] ?? null),
            'items' => $definition['lines'] !== null ? Editor::items(array_column($values['lines'], 'item')) : null,
            'columns' => Editor::columns($definition['table']),
            'lineColumns' => Editor::columns($definition['lines']),
            'issuerMissing' => Editor::issuerMissing($kind),
            'previewUrl' => isset($layout) ? admin_urls('data', $definition['table'], 'document_preview', $layout->uuid) : null,
            'pdfUrl' => isset($layout, $value) ? admin_urls('data', $definition['table'], $value->id, 'document', $layout->uuid) : null,
            'saveUrl' => isset($value) ? Sales::url('save', $kind, strval($value->id)) : Sales::url('save', $kind),
            'listUrl' => Sales::url('list', $kind),
            // the next steps of a saved document (Exment 7.3.1): copy, send by mail, every month
            'conversions' => isset($value) ? Actions::conversions($definition['table']) : [],
            'sendUrl' => isset($value) && Actions::deliveriesUsable() ? admin_urls('data', $definition['table'], $value->id, 'document_delivery') : null,
            'scheduleUrl' => isset($value) && $kind === 'invoice' && Actions::schedulesUsable() ? Sales::url('schedule', strval($value->id)) : null,
        ]);
    }

    protected function denied(string $message, int $status = 403)
    {
        return response(view(Sales::view('denied'), ['message' => $message])->render(), $status);
    }
}
