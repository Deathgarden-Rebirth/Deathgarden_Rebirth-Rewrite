<?php

namespace App\Http\Controllers\Web\Admin\Tools;

use App\Enums\Auth\Permissions;
use App\Http\Requests\Api\Admin\Tools\SaveProfanityTermRequest;
use App\Models\Admin\ProfanityTerm;
use App\Services\Moderation\ProfanityCategory;
use App\Services\Moderation\ProfanityFilter;
use App\Services\Moderation\ProfanityTermImporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Redirect;
use Session;

class ProfanityTermsController extends AdminToolController
{
    protected static string $name = 'Profanity Terms';

    protected static string $description = 'Chat Filter Word Lists';

    protected static string $iconComponent = 'icons.clipboard';

    protected static Permissions $neededPermission = Permissions::CHAT_REPORTS;

    public function index(Request $request, ProfanityFilter $filter)
    {
        $search = trim((string) $request->query('search', ''));
        $language = array_key_exists($request->query('language'), ProfanityTerm::LANGUAGES) ? $request->query('language') : null;
        $category = ProfanityCategory::tryFrom((string) $request->query('category', ''));
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : null;
        $test = (string) $request->query('test', '');

        $query = ProfanityTerm::query();

        if ($search !== '') {
            $like = '%'.addcslashes($search, '\\%_').'%';
            $query->where(fn (Builder $query) => $query->where('term', 'like', $like)->orWhere('notes', 'like', $like));
        }
        if ($language !== null) {
            $query->where('language', $language);
        }
        if ($category !== null) {
            $query->where('category', $category->value);
        }
        if ($status !== null) {
            $query->where('is_active', $status === 'active');
        }

        $terms = $query->orderBy('language')->orderBy('category')->orderBy('term')->paginate(50)->withQueryString();

        $counts = ProfanityTerm::query()
            ->where('is_active', true)
            ->groupBy('language', 'category')
            ->select('language', 'category', DB::raw('count(*) as total'))
            ->toBase()
            ->get()
            ->groupBy('language')
            ->map(fn ($rows) => $rows->pluck('total', 'category'));

        $testResult = null;
        if (trim($test) !== '') {
            $explained = $filter->matcher()->explain($test);
            $testResult = $explained + ['name' => $filter->sanitizeName($test, $explained['result'])];
        }

        return view('admin.tools.profanity-terms', [
            'terms' => $terms,
            'counts' => $counts,
            'search' => $search,
            'language' => $language,
            'category' => $category,
            'status' => $status,
            'test' => $test,
            'testResult' => $testResult,
        ]);
    }

    public function store(SaveProfanityTermRequest $request)
    {
        ProfanityTerm::create([
            'term' => $request->term,
            'category' => $request->category,
            'language' => $request->language,
            'notes' => $request->notes,
            'is_active' => true,
            'source' => ProfanityTerm::SOURCE_ADMIN,
        ]);

        Session::flash('alert-success', "Added \"".e($request->term)."\".");

        return Redirect::back();
    }

    public function update(SaveProfanityTermRequest $request, ProfanityTerm $profanityTerm)
    {
        $profanityTerm->fill([
            'term' => $request->term,
            'category' => $request->category,
            'language' => $request->language,
            'notes' => $request->notes,
            'is_active' => $request->isActive,
        ])->save();

        Session::flash('alert-success', "Saved \"".e($profanityTerm->term)."\".");

        return Redirect::back();
    }

    public function toggle(ProfanityTerm $profanityTerm)
    {
        $profanityTerm->is_active = ! $profanityTerm->is_active;
        $profanityTerm->save();

        Session::flash('alert-success', ($profanityTerm->is_active ? 'Enabled' : 'Disabled')." \"".e($profanityTerm->term)."\".");

        return Redirect::back();
    }

    public function destroy(ProfanityTerm $profanityTerm)
    {
        $profanityTerm->delete();

        Session::flash('alert-success', "Deleted \"".e($profanityTerm->term)."\".");

        return Redirect::back();
    }

    public function import(Request $request, ProfanityTermImporter $importer)
    {
        $stats = $importer->import($request->boolean('overwrite'));

        Session::flash('alert-success', "Imported the bundled lists: {$stats['added']} added, {$stats['updated']} updated, {$stats['unchanged']} unchanged.");

        return Redirect::back();
    }
}
