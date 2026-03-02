<?php

namespace App\Jobs;

use App\Models\Task;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendTaskNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 5;

    /**
     * The number of seconds to wait before retrying the job.
     */
    public int $backoff = 30;

    /**
     * The task instance.
     */
    protected Task $task;

    /**
     * The notification type.
     */
    protected string $notificationType;

    /**
     * Create a new job instance.
     */
    public function __construct(Task $task, string $notificationType = 'created')
    {
        $this->task = $task;
        $this->notificationType = $notificationType;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        Log::info("Sending notification for task: {$this->task->id} - Type: {$this->notificationType}");

        // Get assignees to notify
        $assignees = $this->task->assignees;

        foreach ($assignees as $user) {
            $this->sendNotificationToUser($user, $this->notificationType);
        }

        // Also notify the creator
        if ($this->task->creator) {
            $this->sendNotificationToUser($this->task->creator, $this->notificationType);
        }

        Log::info("Notifications sent for task: {$this->task->id}");
    }

    /**
     * Send notification to a specific user.
     */
    protected function sendNotificationToUser($user, string $type): void
    {
        $message = $this->getNotificationMessage($type);

        Log::info("Notification to user {$user->id}: {$message}");
        
        // In a real application, you would:
        // - Send email notification
        // - Send push notification
        // - Send in-app notification
        // Example: Notification::send($user, new TaskNotification($this->task, $type));
    }

    /**
     * Get the notification message based on type.
     */
    protected function getNotificationMessage(string $type): string
    {
        return match ($type) {
            'created' => "New task '{$this->task->title}' has been created.",
            'status_changed' => "Task '{$this->task->title}' status has been changed to '{$this->task->status}'.",
            'assigned' => "You have been assigned to task '{$this->task->title}'.",
            'updated' => "Task '{$this->task->title}' has been updated.",
            'deleted' => "Task '{$this->task->title}' has been deleted.",
            default => "Task '{$this->task->title}' has been updated.",
        };
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("Failed to send notification for task: {$this->task->id}");
        Log::error($exception->getMessage());
    }
}
