<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreClothingItemRequest;
use App\Models\ClothesCategory;
use App\Models\ClothingItem;
use App\Support\MediaStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class ClothingItemController extends Controller
{
    public function store(StoreClothingItemRequest $request, ClothesCategory $category): RedirectResponse
    {
        $data = $this->withPhoto($request->validated(), $request->file('image'));

        $category->clothingItems()->create($data);

        return back()->with('status', 'Clothing item added.');
    }

    /**
     * Standalone entry point (category chosen via a picker in the form itself,
     * not implied by the URL) -- e.g. the "New item" card on the categories
     * index page, for adding an item without first drilling into a category.
     */
    public function storeStandalone(StoreClothingItemRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $category = ClothesCategory::findOrFail($data['clothes_category_id']);
        unset($data['clothes_category_id']);

        $category->clothingItems()->create($this->withPhoto($data, $request->file('image')));

        return back()->with('status', "Clothing item added to {$category->name}.");
    }

    public function update(StoreClothingItemRequest $request, ClothesCategory $category, ClothingItem $item): RedirectResponse
    {
        $oldPath = $item->image_path;

        // The new photo is saved FIRST; the old one is only deleted once the
        // item points at the new one -- a failed upload keeps the old photo.
        $data = $this->withPhoto($request->validated(), $request->file('image'));

        $item->update($data);

        if (isset($data['image_path'])) {
            MediaStorage::delete($oldPath);
        }

        return back()->with('status', 'Clothing item updated.');
    }

    public function destroy(ClothesCategory $category, ClothingItem $item): RedirectResponse
    {
        MediaStorage::delete($item->image_path);

        $item->delete();

        return back()->with('status', 'Clothing item removed.');
    }

    /**
     * Saves the uploaded photo (if any) and adds its path/type/size to $data.
     * A storage failure becomes an error on the photo field instead of a
     * silently lost photo.
     */
    protected function withPhoto(array $data, ?UploadedFile $file): array
    {
        unset($data['image']);

        if (! $file) {
            return $data;
        }

        try {
            $data['image_path'] = MediaStorage::store($file, 'clothing-items');
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['image' => $e->getMessage()]);
        }

        $data['image_mime'] = $file->getMimeType();
        $data['image_size'] = $file->getSize();

        return $data;
    }
}
