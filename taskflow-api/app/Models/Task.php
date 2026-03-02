<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'title',
        'description',
        'status',
        'due_date',
        'created_by'
    ];

    // Relations
    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the users assigned to this task (many-to-many).
     */
    public function assignees()
    {
        return $this->belongsToMany(User::class, 'task_user')
                    ->withPivot('assigned_at')
                    ->withTimestamps();
    }

    /**
     * Get the tags associated with this task (many-to-many).
     */
    public function tags()
    {
        return $this->belongsToMany(Tag::class, 'task_tag')
                    ->withTimestamps();
    }

    /**
     * Get the comments for this task.
     */
    public function comments()
    {
        return $this->hasMany(Comment::class);
    }
}
