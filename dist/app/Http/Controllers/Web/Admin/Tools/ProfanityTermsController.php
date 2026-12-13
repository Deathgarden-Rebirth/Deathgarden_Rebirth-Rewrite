<?php

namespace App\Http\Controllers\Web\Admin\Tools;

use App\Enums\Auth\Permissions;
use App\Http\Requests\Api\Admin\Tools\SaveProfanityTermRequest;
use App\Models\Admin\ProfanityTerm;
use App\Services\Moderation\ProfanityCategory;
use App\Services\Moderation\ProfanityCollision;
use App\Services\Moderation\ProfanityFilter;
use App\Services\Moderation\ProfanityMatch;
use App\Services\Moderation\ProfanityTermImporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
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
        $onlyColliding = $request->boolean('colliding');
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
        if ($onlyColliding) {
            $collidingIds = (clone $query)
                ->whereIn('category', array_map(fn (ProfanityCategory $category) => $category->value, array_filter(ProfanityCategory::cases(), fn (ProfanityCategory $category) => $category->blocks())))
                ->get(['id', 'term', 'category', 'language'])
                ->filter(fn (ProfanityTerm $term) => ! $filter->collisions($term->term, $term->category, $term->language)->isEmpty())
                ->pluck('id');
            $query->whereIn('id', $collidingIds);
        }

        $terms = $query->orderBy('language')->orderBy('category')->orderBy('term')->paginate(50)->withQueryString();

        $collisions = [];
        foreach ($terms as $term) {
            $collisions[$term->id] = $filter->collisions($term->term, $term->category, $term->language);
        }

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
            $testResult = $explained + [
                'name' => $filter->sanitizeName($test, $explained['result']),
                'collisions' => array_map(
                    fn (ProfanityMatch $match) => $filter->collisions($match->term, $match->category, $match->language),
                    $explained['result']->matches,
                ),
            ];
        }

        return view('admin.tools.profanity-terms', [
            'terms' => $terms,
            'collisions' => $collisions,
            'counts' => $counts,
            'search' => $search,
            'language' => $language,
            'category' => $category,
            'status' => $status,
            'onlyColliding' => $onlyColliding,
            'test' => $test,
            'testResult' => $testResult,
        ]);
    }

    public function store(SaveProfanityTermRequest $request, ProfanityFilter $filter)
    {
        $warning = $this->collisionWarning($request, $filter, route('profanity-terms.store'));
        if ($warning !== null) {
            return $warning;
        }

        ProfanityTerm::create([
            'term' => $request->term,
            'category' => $request->category,
            'language' => $request->language,
            'notes' => $request->notes,
            'is_active' => true,
            'allow_collision' => $request->allowCollision,
            'source' => ProfanityTerm::SOURCE_ADMIN,
        ]);

        Session::flash('alert-success', "Added \"".e($request->term)."\".");

        return Redirect::back();
    }

    public function update(SaveProfanityTermRequest $request, ProfanityTerm $profanityTerm, ProfanityFilter $filter)
    {
        $warning = $this->collisionWarning($request, $filter, route('profanity-terms.update', ['profanityTerm' => $profanityTerm->id]));
        if ($warning !== null) {
            return $warning;
        }

        $profanityTerm->fill([
            'term' => $request->term,
            'category' => $request->category,
            'language' => $request->language,
            'notes' => $request->notes,
            'is_active' => $request->isActive,
            'allow_collision' => $request->allowCollision,
        ])->save();

        Session::flash('alert-success', "Saved \"".e($profanityTerm->term)."\".");

        return Redirect::back();
    }

    /**
     * Sends the admin back with a warning when the entry would block common words, unless they confirmed it.
     */
    private function collisionWarning(SaveProfanityTermRequest $request, ProfanityFilter $filter, string $action): ?RedirectResponse
    {
        if ($request->allowCollision) {
            return null;
        }

        $collision = $filter->collisions($request->term, $request->category, $request->language);
        if ($collision->isEmpty()) {
            return null;
        }

        return Redirect::back()->withInput()->with('profanity-collision', [
            'action' => $action,
            'term' => $request->term,
            'category' => $request->category->value,
            'language' => $request->language,
            'notes' => $request->notes,
            'is_active' => $request->isActive,
            'collision' => $collision->toArray(),
            'suggestions' => ProfanityCollision::suggestions($request->term),
        ]);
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
