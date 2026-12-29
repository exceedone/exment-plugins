<?php

namespace App\Plugins\ExmentExpense;

use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Model\File as ExmentFile;
use Exceedone\Exment\Model\System;
use Exceedone\Exment\Services\AiFeatures\ByoAiOcrConsent;
use Exceedone\Exment\Services\Features;
use Exceedone\Exment\Services\Plugin\PluginPageBase;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * The screens of the expense claims, on the tables of the request pack.
 *
 * Exment stops the addresses of the plugin while its feature is off (Feature::APP); the methods ask again, so a site
 * without the feature management behaves the same. Before the setup an administrator is sent to it, the others see
 * that it is not ready.
 */
class PluginPage extends PluginPageBase
{
    /** @var bool the feature and the menu were seen to in this process */
    protected static $registered = false;

    /**
     * Exment builds this class on every request (its views, its words), which makes it the place to register the
     * feature, the entry of the menu and what the plugin listens to.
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
            \Log::error('ExmentExpense could not register its feature: ' . $e->getMessage());
        }
        PluginEvent::listen();
        try {
            if (Feature::available() && Feature::on()) {
                // kept between requests (Menu::ensureOnce): no query here
                Menu::ensureOnce($plugin);
            }
        } catch (\Throwable $e) {
            \Log::error('ExmentExpense could not add its menu: ' . $e->getMessage());
        }
        try {
            if (Feature::available()) {
                PackSwitch::follow($plugin, Feature::on());
            }
        } catch (\Throwable $e) {
            \Log::error('ExmentExpense could not turn the request pack with its feature: ' . $e->getMessage());
        }
    }

    /** The screens draw their own title: no header of Exment with the name of the plugin above it. */
    public function _showHeader()
    {
        return false;
    }

    // ---- screens ---------------------------------------------------------------------------

    /** The claims, a page of them, and the totals by item of a month. The address says which: 「戻る」 shows the same. */
    public function index()
    {
        return $this->screen('index', Pack::trans('js.claims'), function () {
            $months = Totals::months();
            $month = request()->query('month');
            $create = Claims::claims()->enableCreate() === true;
            return $this->listData(in_array($month, $months, true) ? $month : ($months[0] ?? '')) + [
                'months' => $months,
                'open' => $create ? Totals::open(now()->format('Y-m')) : [],
                'items' => $this->items(),
                'can_create' => $create,
                'ocr' => Ocr::enabled(),
                'setup' => Pack::isAdmin() ? $this->base('setup') : null,
            ];
        });
    }

    /** 集計: by month, item and department, of the claims the login user may see. */
    public function summary()
    {
        return $this->screen('summary', Pack::trans('js.summary'), function () {
            $years = Totals::years();
            return ['years' => $years, 'sums' => Totals::ofYear($years[0] ?? ''), 'items' => $this->items()];
        });
    }

    public function create()
    {
        return $this->screen('edit', Pack::trans('js.claims'), function () {
            abort_if(Claims::claims()->enableCreate() !== true, 403, Pack::trans('error.no_right'));
            $user = \Exment::user();
            $department = optional($user->belong_organizations->first())->id;
            return $this->editData([
                'id' => null,
                'title' => '',
                'month' => $this->monthOf(request()->query('month')),
                'apply_date' => now()->format('Y-m-d'),
                'department' => strval($department),
                'department_name' => strval(optional(Claims::organization($department))->getValue('organization_name')),
                'note' => '',
                'user' => Claims::userName(\Exment::getUserId()),
                'user_id' => \Exment::getUserId(),
                'total' => 0,
                'can_edit' => true,
                'status' => ['name' => Claims::statusName(null), 'kind' => 'draft'],
                'approver' => ['name' => '', 'date' => null],
                'actions' => [],
                'comment' => null,
                'rows' => [],
            ]);
        });
    }

    public function edit($id)
    {
        return $this->screen('edit', Pack::trans('js.claims'), fn () => $this->editData($this->claimData(Claims::find($id))));
    }

    /** 月の明細をまとめて編集: every claim of the same person and month, on one screen. */
    public function bulk($id)
    {
        return $this->screen('bulk', Pack::trans('js.bulk_title'), function () use ($id) {
            $claim = Claims::find($id);
            return $this->editData($this->claimData($claim)) + ['claims' => $this->monthData($claim)];
        });
    }

    /** 領収書の参照. */
    public function receipts($id, $detail = null)
    {
        return $this->screen('receipts', Pack::trans('field.receipt'), fn () => [
            'claim' => $this->claimData(Claims::find($id)),
            'detail' => ctype_digit(strval($detail)) ? intval($detail) : null,
            'items' => $this->items(),
        ] + $this->choices());
    }

    public function setup()
    {
        $this->adminOnly();
        $ready = Setup::ready();
        return $this->page($this->pluginView('setup', [
            'base' => $this->base(),
            'checks' => Setup::check($this->plugin),
            'ready' => $ready,
            'ocr' => $ready && Ocr::enabled(),
            // where an administrator turns it on, as Exment calls these places
            'ocrNames' => ['agent' => Features::label('ai_agent'), 'feature' => Features::label('byo_ai_ocr'), 'guard' => exmtrans('ai_guard.header'), 'model' => exmtrans('ai_guard.ocr.model')],
            'ocrClosed' => $ready ? Ocr::closed() : [],
            'projectLabel' => $ready ? Claims::projectLabel() : '',
            'css' => $this->asset('app.css'),
        ]), Pack::trans('setup.title'));
    }

    public function runSetup()
    {
        $this->adminOnly();
        try {
            Setup::run($this->plugin);
            admin_toastr(Pack::trans('setup.done'));
        } catch (LockTimeoutException $e) {
            admin_toastr(Pack::trans('setup.busy'), 'warning');
        } catch (ValidationException $e) {
            admin_toastr(strval(collect($e->errors())->flatten()->first()), 'error');
        } catch (\Throwable $e) {
            // what is made already is kept: the next press goes on from there
            \Log::error($e);
            admin_toastr(Pack::trans('setup.failed'), 'error');
        }
        return redirect($this->base('setup'));
    }

    /** The name of プロジェクト名等: the view name of the column, so the standard screens show it too. */
    public function saveProjectLabel()
    {
        $this->adminOnly();
        abort_if(!Setup::ready(), 409, Pack::trans('not_ready'));
        $label = request()->input('project_label');
        $label = is_string($label) ? trim($label) : '';
        if ($label === '' || mb_strlen($label) > 30) {
            admin_toastr(Pack::trans('setup.project_error'), 'error');
        } else {
            Setup::renameProject($label);
            admin_toastr(Pack::trans('setup.project_done', ['label' => $label]));
        }
        return redirect($this->base('setup'));
    }

    // ---- what the screens call -------------------------------------------------------------

    public function data($id)
    {
        return $this->json(fn () => ['claim' => $this->claimData(Claims::find($id))]);
    }

    /** Who may be asked to approve a claim: asked for when a step wants somebody chosen. A company has hundreds of people. */
    public function approvers($id)
    {
        return $this->json(function () use ($id) {
            Claims::find($id);
            return ['approvers' => (object)Claims::approvers()];
        });
    }

    /** Another page, order or month of the list. */
    public function claims()
    {
        return $this->json(fn () => $this->listData($this->monthOf(request()->query('month'))));
    }

    /** @return array{list: array<string, mixed>, totals: array<string, mixed>} */
    protected function listData(string $month): array
    {
        $list = Totals::page(request()->query());
        return ['list' => $list, 'totals' => Totals::ofMonth($month, $list['mine'])];
    }

    /** 集計 of another year. */
    public function sums()
    {
        return $this->json(function () {
            $year = request()->query('year');
            return ['sums' => Totals::ofYear(is_string($year) && preg_match('/^\d{4}$/D', $year) ? $year : (Totals::years()[0] ?? ''))];
        });
    }

    /** What 前月から複写 offers: the claims of the same applicant that have lines. */
    public function sources()
    {
        return $this->json(function () {
            $id = request()->query('claim');
            $claim = is_nullorempty($id) ? null : Claims::find($id);
            return ['sources' => Totals::sources(intval($claim ? $claim->created_user_id : \Exment::getUserId()), optional($claim)->id)];
        });
    }

    /** The lines of the chosen one. */
    public function sourceRows($id)
    {
        return $this->json(fn () => ['rows' => Claims::rowsToArray(Claims::find($id))]);
    }

    public function store()
    {
        return $this->json(fn () => $this->saveClaim(null));
    }

    public function update($id)
    {
        return $this->json(fn () => $this->saveClaim(Claims::find($id)));
    }

    /** @return array{claim: array<string, mixed>, ids: array<int, int>} ids: the lines as the screen gave them */
    protected function saveClaim(?CustomValue $claim): array
    {
        $input = request()->json()->all();
        $claim = is_null($claim) ? Claims::create($input, $ids) : Claims::save($claim, $this->drawn($input), $ids);
        return ['claim' => $this->claimData($claim), 'ids' => $ids];
    }

    /**
     * What a screen sends to change a claim: with the version it was drawn with, and the key of the screen (Claims::knows).
     * Without a version nobody could tell what another tab has saved meanwhile: it is refused as an old screen (Claims
     * asks who may change the claim first).
     */
    protected function drawn(array $input): array
    {
        $version = $input['version'] ?? null;
        return ['version' => is_string($version) && $version !== '' ? $version : 'none'] + $input;
    }

    /** まとめて保存: the claims of the month that were changed. */
    public function saveMonth()
    {
        return $this->json(function () {
            $input = request()->json()->all();
            $claims = array_values((array)($input['claims'] ?? []));
            abort_if(count($claims) === 0, 422, Pack::trans('error.no_change'));
            Claims::saveMonth(array_map(fn ($claim) => $this->drawn((array)$claim + ['screen' => $input['screen'] ?? null]), $claims));
            System::clearRequestSession();
            return ['claims' => $this->monthData(Claims::find($claims[0]['id'] ?? null))];
        });
    }

    /** @return array<int, array<string, mixed>> */
    protected function monthData(CustomValue $claim): array
    {
        return Claims::toArrays(Claims::ofMonth($claim), $this->base());
    }

    public function updateDetail($id, $detail)
    {
        return $this->json(function () use ($id, $detail) {
            $claim = Claims::find($id);
            return ['claim' => $this->claimData(Claims::saveRow($claim, Claims::findRow($claim, $detail), $this->drawn(request()->json()->all())))];
        });
    }

    public function action($id)
    {
        return $this->json(function () use ($id) {
            $input = request()->json()->all();
            $text = fn (string $key) => is_scalar($input[$key] ?? null) ? strval($input[$key]) : '';
            Claims::runAction(Claims::find($id), $text('action'), $text('comment'), array_map('strval', array_filter((array)($input['users'] ?? []), 'is_scalar')), $text('seen'));
            System::clearRequestSession();
            // the approver may lose the claim from sight after the step: then only "done"
            $claim = Claims::claims()->getValueModel()->query()->find(intval($id));
            return ['claim' => $claim ? $this->claimData($claim) : null];
        });
    }

    public function ocr()
    {
        return $this->json(function () {
            // the file goes to the AI and is paid for: only for a person who makes claims, as in the AI-OCR of Exment
            abort_if(Claims::claims()->enableCreate() !== true, 403, Pack::trans('error.no_right'));
            $file = $this->upload();
            if (!Ocr::enabled()) {
                return ['result' => Ocr::result([], Pack::trans('js.off_note'))];
            }
            if (!Ocr::supports($file)) {
                return ['result' => Ocr::result([], Ocr::notSupported($file))];
            }
            $consent = Ocr::consentText();
            if (!is_null($consent)) {
                if (!request()->boolean('consent')) {
                    return ['consent' => $consent];
                }
                // kept only now, for a file that is going to be read
                ByoAiOcrConsent::give();
            }
            return ['result' => Ocr::read($file, request()->input('word'))];
        });
    }

    /** What the AI has read, or that it is still reading: the screen asks every two seconds. */
    public function ocrAnswer($id)
    {
        return $this->json(function () use ($id) {
            $result = Ocr::check($id);
            abort_if(is_null($result), 404);
            return ['result' => $result];
        });
    }

    // ---- files -----------------------------------------------------------------------------

    public function receiptFile($id, $detail): Response
    {
        return $this->showFile($id, $detail, Claims::RECEIPT);
    }

    public function uploadReceipt($id, $detail)
    {
        return $this->uploadFile($id, $detail, Claims::RECEIPT);
    }

    public function deleteReceipt($id, $detail)
    {
        return $this->deleteFile($id, $detail, Claims::RECEIPT);
    }

    /** 代わりの証跡 of a line without a receipt. */
    public function evidenceFile($id, $detail): Response
    {
        return $this->showFile($id, $detail, Claims::EVIDENCE);
    }

    public function uploadEvidence($id, $detail)
    {
        return $this->uploadFile($id, $detail, Claims::EVIDENCE);
    }

    public function deleteEvidence($id, $detail)
    {
        return $this->deleteFile($id, $detail, Claims::EVIDENCE);
    }

    protected function uploadFile($id, $detail, string $column): JsonResponse
    {
        return $this->json(function () use ($id, $detail, $column) {
            $claim = Claims::find($id);
            $row = Claims::findRow($claim, $detail);
            $file = $this->upload();
            return $this->changeFile($claim, 'error.file_locked', function ($claim) use ($row, $file, $column) {
                Claims::attach($claim, $row, $file, $column);
                return $row;
            });
        });
    }

    /** 「使う」 of カメラで撮る: a new line with the picture. */
    public function addPhoto($id)
    {
        return $this->json(function () use ($id) {
            $claim = Claims::find($id);
            $file = $this->upload();
            return $this->changeFile($claim, 'error.photo_locked', fn ($claim) => Claims::addPhoto($claim, $file, request()->input('key')));
        });
    }

    /** The file of the request, of a type and a size a receipt may have. */
    protected function upload(): UploadedFile
    {
        $file = request()->file('file');
        if (!($file instanceof UploadedFile) || is_null(Claims::fileType($file))) {
            Claims::fail(Claims::fileError());
        }
        return $file;
    }

    /**
     * @param string $refused the word when the claim cannot be changed
     * @param \Closure $do puts a file on a line or takes it off, and gives the line back
     * @return array{version: string|null, seen: string|null, row: array<string, mixed>} version, seen: the ones the screen goes on
     *     with. null: another screen has changed the claim meanwhile. The file is changed all the same, the next saving of this
     *     screen is refused (version), or its next step (seen)
     */
    protected function changeFile(CustomValue $claim, string $refused, \Closure $do): array
    {
        $screen = request()->only(['version', 'seen', 'screen']);
        // asked while the claim is held: nothing of another tab comes in between unseen
        return Claims::change($claim, $refused, function ($claim) use ($do, $screen) {
            $knows = Claims::knows($claim, $screen);
            $saw = Claims::seen($claim) === ($screen['seen'] ?? null);
            $id = $do($claim)->id;
            return ['version' => $knows ? Claims::left($claim, $screen) : null, 'seen' => $saw ? Claims::seen($claim) : null,
                'row' => Claims::rowToArray($claim, Claims::findRow($claim, $id), $this->base())];
        });
    }

    protected function deleteFile($id, $detail, string $column): JsonResponse
    {
        return $this->json(function () use ($id, $detail, $column) {
            $claim = Claims::find($id);
            $row = Claims::findRow($claim, $detail);
            return $this->changeFile($claim, 'error.file_locked', function ($claim) use ($row, $column) {
                Claims::detach($claim, $row, $column);
                return $row;
            });
        });
    }

    /**
     * A file of a line (who may see the claim may see it). A copy setting of Exment and an import can give a line the file of another
     * record: then it is asked for that one too, as Exment does on its own pages.
     */
    protected function showFile($id, $detail, string $column): Response
    {
        $this->usable();
        $row = Claims::findRow(Claims::find($id), $detail);
        $path = array_get($row->value, $column);
        abort_if(is_nullorempty($path), 404);
        $file = ExmentFile::getData($path);
        abort_if(!is_null($file) && !is_nullorempty($file->parent_id) && !($file->parent_type === Claims::DETAIL && intval($file->parent_id) === intval($row->id))
            && optional(CustomTable::getEloquent($file->parent_type))->hasPermissionData($file->parent_id) !== true, 404);
        $content = is_null($file) ? null : ExmentFile::getFile($path);
        abort_if(is_null($content), 404);

        $name = strval($file->filename);
        // a file of another type (put on the standard form) is only downloaded, never shown by the browser
        $type = Claims::FILE_TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? null;
        $inline = !is_null($type) && !request()->boolean('download');
        return response($content, 200, [
            'Content-Type' => $type ?? 'application/octet-stream',
            'Content-Disposition' => static::named($inline ? 'inline' : 'attachment', $name, 'receipt_' . $row->id),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-cache',
        ]);
    }

    public function excel($id): Response
    {
        $this->usable();
        $claim = Claims::find($id);
        try {
            [$name, $content] = Excel::make($claim, $this->base());
        } catch (ValidationException $e) {
            // too many lines: the screen says so before it asks for the file
            abort(422, strval(collect($e->errors())->flatten()->first()));
        }
        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => static::named('attachment', $name, 'expense_' . $claim->id),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    // ---- helpers ---------------------------------------------------------------------------

    /** The name of a file: as it is, and before it a plain one for what does not know that form (the file was called "excel" there). */
    protected static function named(string $kind, string $name, string $plain): string
    {
        $type = preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($name, PATHINFO_EXTENSION)));
        return $kind . '; filename="' . $plain . ($type === '' ? '' : '.' . $type) . '"; filename*=UTF-8\'\'' . rawurlencode($name);
    }

    /** A screen of the plugin: its data as JSON for public/app.js. */
    protected function screen(string $page, string $title, \Closure $data)
    {
        if (!Feature::on()) {
            return response($this->pluginView('message', ['text' => Pack::trans('denied')])->render(), 403);
        }
        if (!Setup::ready()) {
            return Pack::isAdmin() ? redirect($this->base('setup')) : $this->page($this->pluginView('message', ['text' => Pack::trans('not_ready')]));
        }
        return $this->page($this->pluginView('app', [
            'page' => $page,
            // me: whose screen it is (samePerson)
            'data' => $data() + ['base' => $this->base(), 'token' => csrf_token(), 'me' => \Exment::getUserId(), 'words' => Pack::words()],
            'css' => $this->asset('app.css'),
            'js' => $this->asset('app.js'),
        ]), $title);
    }

    /**
     * A page with its name as the title of the browser tab ("<site> | <title>"). The screens draw their own heading, so
     * the one of Exment stays out of sight.
     *
     * @param \Illuminate\Contracts\View\View $view
     */
    protected function page($view, string $title = '')
    {
        $app = Pack::trans('title');
        $title = $title === '' || mb_strpos($title, $app) !== false ? ($title ?: $app) : $title . ' - ' . $app;
        foreach (['ExmentAdminCore\Admin\Layout\Content', 'Encore\Admin\Layout\Content'] as $class) {
            if (class_exists($class)) {
                $content = new $class();
                $content->row('<style>section.content-header > h1{height:0;overflow:hidden;visibility:hidden}</style>' . $view->render());
                return response($content->header($title));
            }
        }
        return $view;
    }

    protected function editData(array $claim): array
    {
        return [
            'claim' => $claim,
            'items' => $this->items(),
            'check_items' => Items::CHECK,
            'needs_invoice' => Items::NEEDS_INVOICE,
            'free_under' => Items::FREE_UNDER,
            'rows_max' => Excel::form()['lines'],
            'file_max' => Claims::fileMax(),
            'departments' => Claims::organizations(),
            'project_label' => Claims::projectLabel(),
            'ocr' => Ocr::enabled(),
            'ocr_pdf' => Ocr::readsPdf(),
        ] + $this->choices();
    }

    /** The values a line chooses from, and what it may lack. */
    protected function choices(): array
    {
        return [
            'tax' => Claims::names('tax', Claims::TAX),
            'reasons' => Claims::names('reasons', Claims::REASONS),
            'needs' => Claims::names('needs', Claims::NEEDS),
        ];
    }

    protected function claimData(CustomValue $claim): array
    {
        return Claims::toArray($claim, $this->base());
    }

    protected function items(): array
    {
        return array_map(fn ($item) => ['id' => $item['id'], 'no' => $item['no'], 'name' => $item['name'], 'tax' => $item['tax'], 'no_invoice' => $item['no_invoice']], array_values(Items::all()));
    }

    /** YYYY-MM as it was asked, else this month. */
    protected function monthOf($month): string
    {
        return is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month) ? $month : now()->format('Y-m');
    }

    protected function base(string $path = ''): string
    {
        return $path === '' ? $this->plugin->getFullUrl() : $this->plugin->getFullUrl($path);
    }

    protected function asset(string $file): string
    {
        return $this->base('public/' . $file) . '?ver=' . $this->getAssetVersion($file);
    }

    protected function adminOnly(): void
    {
        abort_if(!Feature::on(), 403, Pack::trans('denied'));
        abort_if(!Pack::isAdmin(), 403);
    }

    /** The feature on and the setup done, for what is not a screen. */
    protected function usable(): void
    {
        abort_if(!Feature::on(), 403, Pack::trans('denied'));
        abort_if(!Setup::ready(), 409, Pack::trans('not_ready'));
    }

    /**
     * What a screen sends says whose it is. Somebody else may have logged in since, in another tab, and app.js goes on with the login
     * there is now: what was typed for one person would become the claim of another one.
     */
    protected function samePerson(): void
    {
        $me = request()->header('X-Expense-User');
        abort_if(!is_null($me) && $me !== strval(\Exment::getUserId()), 403, Pack::trans('error.other_person'));
    }

    protected function json(\Closure $do): JsonResponse
    {
        try {
            $this->usable();
            $this->samePerson();
            return response()->json($do());
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        } catch (ModelNotFoundException $e) {
            return response()->json(['message' => Pack::trans('error.not_found')], 404);
        } catch (HttpExceptionInterface $e) {
            $message = $e->getMessage() ?: Pack::trans($e->getStatusCode() === 404 ? 'error.not_found' : 'error.failed');
            return response()->json(['message' => $message], $e->getStatusCode());
        }
    }
}
