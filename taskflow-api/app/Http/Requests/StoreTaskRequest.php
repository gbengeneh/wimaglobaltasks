<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTaskRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'project_id' => 'required|exists:projects,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'required|in:pending,in_progress,completed,cancelled',
            'due_date' => 'nullable|date|after_or_equal:today',
            'assigned_users' => 'nullable|array',
            'assigned_users.*' => 'exists:users,id',
            'tags' => 'nullable|array',
            'tags.*' => 'exists:tags,id',
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'project_id.required' => 'A project is required for the task.',
            'project_id.exists' => 'The selected project does not exist.',
            'title.required' => 'A task title is required.',
            'title.max' => 'The task title cannot exceed 255 characters.',
            'status.required' => 'A task status is required.',
            'status.in' => 'The selected status is invalid. Must be: pending, in_progress, completed, or cancelled.',
            'due_date.after_or_equal' => 'The due date must be today or a future date.',
            'assigned_users.*.exists' => 'One or more selected users do not exist.',
            'tags.*.exists' => 'One or more selected tags do not exist.',
        ];
    }
}
