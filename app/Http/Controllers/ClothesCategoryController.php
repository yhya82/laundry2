<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreClothesCategoryRequest;
use App\Models\ClothesCategory;
use App\Models\ClothingItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClothesCategoryController extends Controller
{
    /**
     * One page for the whole catalog: the categories down the side double
     * as the filter (?category=), the clothes fill a grid next to them.
     */
    public function index(Request $request): View
    {
        $categories = ClothesCategory::withCount('clothingItems')->orderBy('name')->get();
        $current = $request->filled('category') ? $categories->firstWhere('id', $request->integer('category')) : null;
        $search = trim((string) $request->get('q'));

        $clothingItems = ClothingItem::with('category')
            ->when($current, fn ($q) => $q->where('clothes_category_id', $current->id))
            ->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')
            ->paginate(12, pageName: 'item_page')
            ->withQueryString();

        $totalItems = ClothingItem::count();

        return view('catalog.categories.index', compact('categories', 'current', 'search', 'clothingItems', 'totalItems'));
    }

    public function store(StoreClothesCategoryRequest $request): RedirectResponse
    {
        ClothesCategory::create($request->validated());

        return back()->with('status', 'Category created.');
    }

    public function show(ClothesCategory $category): View
    {
        $category->load('clothingItems');

        return view('catalog.categories.show', compact('category'));
    }

    public function update(StoreClothesCategoryRequest $request, ClothesCategory $category): RedirectResponse
    {
        $category->update($request->validated());

        return back()->with('status', 'Category updated.');
    }

    public function destroy(ClothesCategory $category): RedirectResponse
    {
        if ($category->clothingItems()->exists()) {
            return back()->withErrors(['category' => 'Remove or reassign this category\'s clothing items before deleting it.']);
        }

        $category->delete();

        return redirect()->route('catalog.categories')->with('status', 'Category deleted.');
    }
}
