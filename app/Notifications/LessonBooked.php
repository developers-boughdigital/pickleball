<?php

namespace App\Notifications;

use App\Models\CoachBooking;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the coach, when a player books a lesson in their calendar. */
class LessonBooked extends Notification
{
    public function __construct(public CoachBooking $booking) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->booking->loadMissing('venue');
        $player = $booking->user;

        $mail = (new MailMessage)
            ->subject("New lesson booked: {$booking->date->format('D j M')}")
            ->greeting("Hi {$booking->coach->first_name},")
            ->line("{$player->name} booked a lesson with you on ".config('app.name').'.')
            ->line("**When:** {$booking->when()}")
            ->line("**Lesson:** {$booking->lessonLabel()}")
            ->line('**Where:** '.($booking->venue?->name ?? 'To arrange with the player'))
            ->line("**Player’s email:** {$player->email}");

        if ($booking->message) {
            $mail->line("**Their note:** {$booking->message}");
        }

        return $mail
            ->line('Payment is between you and the player. If you can’t make it, cancel the lesson from your coach dashboard and we’ll let them know.')
            ->action('Open your coach dashboard', route('coach.dashboard'));
    }
}
