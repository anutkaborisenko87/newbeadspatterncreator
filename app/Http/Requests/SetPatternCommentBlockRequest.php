<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SetPatternCommentBlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        $moderator = $this->user();

        return $moderator !== null
            && (int) $this->route('discussionPattern')->user_id === (int) $moderator->id
            && !$this->route('user')->is($moderator);
    }

    public function rules(): array
    {
        return [
            'blocked' => ['required', 'boolean'],
        ];
    }
}
