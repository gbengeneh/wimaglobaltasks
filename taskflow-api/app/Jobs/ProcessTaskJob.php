<?php

namespace App\Jobs;

use App\Models\Task;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessTaskJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying the job.
     */
    public int $backoff = 60;

    /**
     * The task instance.
     */
    protected Task $task;

    /**
     * Create a new job instance.
     */
    public function __construct(Task $task)
    {
        $this->task = $task;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        Log::info("Processing task: {$this->task->id} - {$this->task->title}");

        // Process task logic here
        // Examples:
        // - Send notifications
        // - Update related systems
        // - Perform background calculations
        // - Sync with external APIs

        // Example: Log task details
        Log::info("Task Status: {$this->task->status}");
        Log::info("Task Project: {$this->task->project_id}");
        Log::info("Task Assignees: " . $this->task->assignees->count());
        Log::info("Task Tags: " . $this->task->tags->count());
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("Failed to process task: {$this->task->id}");
        Log::error($exception->getMessage());
    }
}
