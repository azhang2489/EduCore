<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class CourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->role === 'admin';
    }

    public function rules(): array
    {
        $courseId = $this->route('course')?->id ?? $this->route('course');

        return [
            'code' => ['required', 'string', 'max:50', 'unique:courses,code,'.$courseId],
            'name' => ['required', 'string', 'max:255'],
            'credits' => ['required', 'integer', 'min:0', 'max:15'],
            'weekly_hours' => ['nullable', 'integer', 'min:0', 'max:30'],
            'description' => ['nullable', 'string'],
        ];
    }
}
