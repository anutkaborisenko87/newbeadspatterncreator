<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PatternCommentFeedRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'after' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
