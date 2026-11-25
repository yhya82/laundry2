<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreClothingItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Only required when the category isn't already fixed by the route
            // (i.e. the standalone /catalog/items form with its own picker).
            'clothes_category_id' => [$this->route('category') ? 'exclude' : 'required', 'exists:clothes_categories,id'],
            'name' => ['required', 'string', 'max:255'],
            // Real images only, in formats every browser shows (no HEIC/SVG),
            // up to 4 MB, and not absurdly small or large.
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:min_width=50,min_height=50,max_width=6000,max_height=6000'],
        ];
    }

    public function messages(): array
    {
        return [
            'image.uploaded' => 'The photo didn\'t upload -- it may be too big. Use one under 4 MB.',
            'image.image' => 'That file isn\'t an image. Use a JPG, PNG or WebP photo.',
            'image.mimes' => 'Use a JPG, PNG or WebP photo (iPhone HEIC photos aren\'t supported -- export as JPG).',
            'image.max' => 'That photo is too big. Use one under 4 MB.',
            'image.dimensions' => 'The photo must be between 50 and 6000 pixels wide and tall.',
        ];
    }
}
