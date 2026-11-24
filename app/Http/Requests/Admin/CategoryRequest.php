<?php

namespace App\Http\Requests\Admin;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Validates the category form (create and edit) before
 * Admin\CategoryController::store()/update() runs. If anything is wrong,
 * Laravel returns to the form with the messages and the typed values.
 */
class CategoryRequest extends FormRequest
{
    /** Header photographs a category may use: the site's own approved images. */
    private const IMAGE_FOLDERS = ['images/categories', 'images/backgrounds'];

    public function authorize(): bool
    {
        return true; // only administrators reach this (route middleware "admin")
    }

    /**
     * Runs before the rules: an empty slug is made from the name
     * ("Grand Tourers" -> "grand-tourers"), and any slug is normalised.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => Str::slug((string) ($this->input('slug') ?: $this->input('name'))),
        ]);
    }

    public function rules(): array
    {
        // On edit, the route gives us the category being changed; its own
        // slug must not count as "already taken".
        $category = $this->route('category');

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required', 'string', 'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', // lowercase words joined by hyphens
                Rule::unique('categories', 'slug')->ignore($category),
            ],
            'headline' => ['required', 'string', 'max:255'],
            'intro' => ['required', 'string', 'max:255'],
            'chapter_title' => ['required', 'string', 'max:255'],
            'title_style' => ['required', Rule::in(['serif', 'condensed'])],
            'hero_image_path' => ['required', Rule::in(self::heroImages())],
            'hero_image_alt' => ['required', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'min:1', 'max:999'],
        ];
    }

    public function messages(): array
    {
        return [
            'slug.regex' => 'The slug may only contain lowercase letters, numbers and single hyphens.',
            'hero_image_path.in' => 'Choose one of the listed photographs.',
        ];
    }

    /** Readable field names in the messages ("The introduction field is required."). */
    public function attributes(): array
    {
        return [
            'intro' => 'introduction',
            'chapter_title' => 'homepage chapter title',
            'title_style' => 'title typeface',
            'hero_image_path' => 'header photograph',
            'hero_image_alt' => 'photograph description',
            'sort_order' => 'order',
        ];
    }

    /**
     * The photographs in public/images/categories and public/images/backgrounds,
     * as paths relative to /public (the format the categories table stores).
     *
     * @return list<string>
     */
    public static function heroImages(): array
    {
        return collect(self::IMAGE_FOLDERS)
            ->flatMap(fn (string $folder) => File::files(public_path($folder)))
            ->filter(fn ($file) => in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'webp'], true))
            ->map(fn ($file) => str_replace('\\', '/', Str::after($file->getPathname(), public_path().DIRECTORY_SEPARATOR)))
            ->sort()
            ->values()
            ->all();
    }

    /** The next free position, used as the default for a new category. */
    public static function nextSortOrder(): int
    {
        return (int) Category::max('sort_order') + 1;
    }
}
