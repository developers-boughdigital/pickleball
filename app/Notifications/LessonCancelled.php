<?php

namespace App\Notifications;

use App\Models\CoachBooking;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the player when the coach (or our team) cancels a lesson, and to the coach when the player does. */
class LessonCancelled extends Notification
{
    /** @param  string  $by  player, coach or staff */
    public function __construct(public CoachBooking $booking, public string $by) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->booking;
        $coach = $booking->coach;
        $toPlayer = $this->by !== 'player';

        $mail = (new MailMessage)->subject("Lesson cancelled: {$booking->date->format('D j M')}");

        if ($toPlayer) {
            return $mail
                ->greeting("Hi {$booking->user->name},")
                ->line(($this->by === 'coach' ? $coach->name() : 'Our team')." cancelled your lesson on {$booking->when()}.")
                ->line('Sorry about that. You can pick another time on their profile.')
                ->action('Book another time', route('explore.coach', $coach));
        }

        return $mail
            ->greeting("Hi {$coach->first_name},")
            ->line("{$booking->user->name} cancelled their lesson on {$booking->when()}.")
            ->line('The time is free again, so another player can book it.')
            ->action('Open your coach dashboard', route('coach.dashboard'));
    }
}
