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
    /** The documents: what the user may make, and the last ones of each kind. */
    public function index()
    {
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
                    'number' => strval($value->getValue($kind['number']) ?? ''),
                    'subject' => $kind['subject'] !== null ? strval($value->getValue($kind['subject']) ?? '') : '',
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
     * @param array<string, mixed> $definition
     */
    protected function editor(string $kind, array $definition, ?CustomValue $value)
    {
        $table = Editor::table($definition['table']);
        $layout = Editor::layout($definition);

        return view(Sales::view('editor'), [
            'kind' => $kind,
            'definition' => $definition,
            'title' => strval($table->table_view_name),
            'value' => $value,
            'values' => Editor::values($definition, $value),
            'choices' => Editor::choices(),
            'columns' => Editor::columns($definition['table']),
            'lineColumns' => Editor::columns($definition['lines']),
            'issuerMissing' => Editor::issuerMissing($kind),
            'previewUrl' => isset($layout) ? admin_urls('data', $definition['table'], 'document_preview', $layout->uuid) : null,
            'pdfUrl' => isset($layout, $value) ? admin_urls('data', $definition['table'], $value->id, 'document', $layout->uuid) : null,
            'saveUrl' => isset($value) ? Sales::url('save', $kind, strval($value->id)) : Sales::url('save', $kind),
        ]);
    }

    protected function denied(string $message, int $status = 403)
    {
        return response(view(Sales::view('denied'), ['message' => $message])->render(), $status);
    }
}
