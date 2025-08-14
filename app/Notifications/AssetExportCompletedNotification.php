<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use App\Models\Template;

class AssetExportCompletedNotification extends Notification
{
    use Queueable;

    protected $downloadUrl;
    /**
     * Create a new notification instance.
     *
     * @param string $downloadUrl
     */
    public function __construct(string $downloadUrl)
    {

        $this->downloadUrl = $downloadUrl;
    }


    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail','database'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your Export File is Ready')
            ->greeting('Hello ' . $notifiable->name . '!')
            ->line('Your exported file is now available for download.')
            ->action('Download Now', $this->downloadUrl)
            ->line('This link will expire in 30 minutes.')
            ->line('Thank you for using our application!');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => 'Your export file is ready for download.',
            'url' => $this->downloadUrl,
            'expires_at' => now()->addMinutes(30)->toDateTimeString(),
        ];
    }
}
