<?php

namespace App\Http\Controllers\Records;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Models\Directorate;
use App\Models\LetterTemplate;
use App\Models\User;
use App\Services\Records\TemplateService;
use App\Support\HtmlBody;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Standard letters and memos. Everyone sees the templates offered to them
 * (everyone's and their own office's) and starts a document from one.
 * Registry (and the Super Admin) keep every template; a Director keeps
 * their own directorate's.
 */
class TemplateController extends Controller
{
    /** Types a template can be for. */
    public const TYPES = [DocumentType::Memo, DocumentType::Letter, DocumentType::Outgoing, DocumentType::Report];

    public static function keepsAll(User $user): bool
    {
        return $user->can(Roles::MANAGE_TEMPLATES);
    }

    /** Directorates whose templates $user keeps. @return int[] */
    public static function keptDirectorates(User $user): array
    {
        return self::keepsAll($user) ? Directorate::pluck('id')->all() : Directorate::where('head_user_id', $user->id)->pluck('id')->all();
    }

    public static function canKeep(User $user, ?LetterTemplate $template = null): bool
    {
        if (self::keepsAll($user)) {
            return true;
        }

        return $template ? $template->directorate_id && in_array($template->directorate_id, self::keptDirectorates($user), true) : self::keptDirectorates($user) !== [];
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $offered = LetterTemplate::offeredTo($user)->with('directorate')->orderBy('document_type')->orderBy('name')->get();
        $kept = collect();
        if (self::keepsAll($user)) {
            $kept = LetterTemplate::with('directorate', 'editor', 'creator')->orderBy('name')->get();
        } elseif ($dirs = self::keptDirectorates($user)) {
            $kept = LetterTemplate::whereIn('directorate_id', $dirs)->with('directorate', 'editor', 'creator')->orderBy('name')->get();
        }

        return view('records.templates.index', ['offered' => $offered, 'kept' => $kept, 'canCreate' => self::canKeep($user)]);
    }

    public function create(Request $request): View
    {
        abort_unless(self::canKeep($request->user()), 403);

        return view('records.templates.form', $this->formData($request->user(), new LetterTemplate(['document_type' => DocumentType::Memo])));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(self::canKeep($request->user()), 403);
        $template = new LetterTemplate;
        $template->created_by = $request->user()->id;
        $this->save($request, $template);

        return redirect()->route('records.templates.index')->with('status', "Template \"{$template->name}\" saved.");
    }

    public function edit(Request $request, LetterTemplate $template): View
    {
        abort_unless(self::canKeep($request->user(), $template), 403);

        return view('records.templates.form', $this->formData($request->user(), $template));
    }

    public function update(Request $request, LetterTemplate $template): RedirectResponse
    {
        abort_unless(self::canKeep($request->user(), $template), 403);
        $this->save($request, $template);

        return redirect()->route('records.templates.index')->with('status', "Template \"{$template->name}\" saved.");
    }

    public function destroy(Request $request, LetterTemplate $template): RedirectResponse
    {
        abort_unless(self::canKeep($request->user(), $template), 403);
        $template->delete();

        return redirect()->route('records.templates.index')->with('status', "Template \"{$template->name}\" removed. Documents already written from it are not affected.");
    }

    private function save(Request $request, LetterTemplate $template): void
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'document_type' => ['required', Rule::in(array_map(fn ($t) => $t->value, self::TYPES))],
            'directorate_id' => [self::keepsAll($user) ? 'nullable' : 'required', 'integer', Rule::in(self::keptDirectorates($user))],
            'subject' => ['required', 'string', 'max:250'],
            'body' => ['required', 'string', 'max:100000'],
            'salutation' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:300'],
            'is_active' => ['boolean'],
        ], ['directorate_id.required' => 'Choose the office this template is for.'], ['directorate_id' => 'office']);

        $body = HtmlBody::clean($data['body']);
        if (trim(strip_tags($body)) === '') {
            throw ValidationException::withMessages(['body' => 'Write the text of the template.']);
        }
        $template->fill([
            'name' => $data['name'], 'document_type' => $data['document_type'], 'directorate_id' => $data['directorate_id'] ?? null,
            'subject' => $data['subject'], 'body' => $body, 'description' => $data['description'] ?? null,
            'meta' => $data['document_type'] === DocumentType::Outgoing->value && ! empty($data['salutation']) ? ['salutation' => $data['salutation']] : null,
            'is_active' => $request->boolean('is_active'),
        ]);
        $template->updated_by = $user->id;
        $template->save();
    }

    private function formData(User $user, LetterTemplate $template): array
    {
        return [
            'template' => $template,
            'types' => collect(self::TYPES)->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all(),
            'directorates' => Directorate::whereIn('id', self::keptDirectorates($user))->ordered()->get(['id', 'name']),
            'keepsAll' => self::keepsAll($user),
            'fields' => TemplateService::FIELDS,
        ];
    }
}
