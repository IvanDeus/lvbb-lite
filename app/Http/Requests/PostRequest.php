<?php

namespace App\Http\Requests;

use App\Exceptions\PictureException;
use App\Models\Post;
use App\Services\PostPictureResizer;
use App\Services\PostPictureStore;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

class PostRequest extends FormRequest
{
    /**
     * @var array<int, array{bytes: string, extension: string, width: int, height: int}>
     */
    private array $preparedPictures = [];

    /**
     * Ownership is checked in the controller so a non-author is redirected to the post
     * instead of seeing a 403, which is how djbb-lite avoids leaking which IDs are theirs.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'max:200'],
            'body' => ['required'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'images' => ['nullable', 'array'],
            'images.*' => ['file', 'max:'.PostPictureResizer::MAX_UPLOAD_KILOBYTES],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'images.array' => 'Please upload pictures using the form.',
            'images.*.file' => PostPictureResizer::REJECTED,
            'images.*.max' => PostPictureResizer::TOO_LARGE,
        ];
    }

    /**
     * Decode and resize the selected uploads once validation has checked the ordinary fields,
     * and check the combined upload-folder limit against the new pictures plus any existing
     * pictures this request removes.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $uploads = $this->file('images', []);

                if (! is_array($uploads)) {
                    $uploads = $uploads === null ? [] : [$uploads];
                }

                $uploads = array_values(array_filter($uploads, fn ($file) => $file !== null));
                $post = $this->route('post');

                try {
                    $this->preparedPictures = app(PostPictureStore::class)->prepare(
                        $uploads,
                        $post instanceof Post ? $post : null,
                        $this->removePictureIds(),
                    );
                } catch (PictureException $exception) {
                    $validator->errors()->add('images', $exception->getMessage());
                }
            },
        ];
    }

    /**
     * Everything but the uploaded files, ready for mass assignment.
     *
     * @return array<string, mixed>
     */
    public function postAttributes(): array
    {
        return Arr::except($this->validated(), ['images', 'remove_images']);
    }

    /**
     * @return array<int, array{bytes: string, extension: string, width: int, height: int}>
     */
    public function pictures(): array
    {
        return $this->preparedPictures;
    }

    /**
     * @return array<int, int>
     */
    public function removePictureIds(): array
    {
        return array_map('intval', (array) $this->input('remove_images', []));
    }
}
