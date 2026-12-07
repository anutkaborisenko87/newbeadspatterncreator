<?php

namespace App\Http\Requests;

use App\Models\Pattern;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SaveBlogPostRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $owner = $this->user()->id;
        $post = $this->route('post');
        return !$this->user()->blog_suspended && !($post && ((int) $post->user_id !== $owner || $post->publication_blocked));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        $owner = $this->user()->id;
        return [
            'title' => ['required', 'string', 'max:255'],
            'intro' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string', $this->input('body_format') === 'html' ? 'max:120000' : 'max:30000'],
            'body_format' => ['sometimes', 'in:markdown,html'],
            'cover' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:5120'],
            'remove_cover' => ['sometimes', 'boolean'],
            'subscribers_only' => ['required', 'boolean'],
            'pattern_id' => ['bail', 'nullable', 'integer', function ($attribute, $value, $fail) use ($owner) {
                $pattern = Pattern::query()->attachableToBlog()->where('user_id', $owner)->find($value);
                if (!$pattern?->hasEditorDrawing()) {
                    $fail('validation.exists')->translate();
                }
            }],
            'allow_download' => ['required', 'boolean'],
            'allow_copy' => ['required', 'boolean'],
            'images' => ['sometimes', 'array', 'max:4'],
            'images.*' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
        ];
    }
}
