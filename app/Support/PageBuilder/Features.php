<?php

namespace App\Support\PageBuilder;

use App\Models\ArticleTag;
use App\Models\Club;
use App\Models\ContactForm;
use App\Support\Articles\Shortcodes;

/**
 * The site's own features (shortcodes) as page-builder blocks, with simple settings instead of
 * typed code: "Contact form" with a list of forms, "Coach finder" with a level, and so on.
 * Only shortcodes switched on in Article studio > Settings are offered.
 */
class Features
{
    /**
     * @return list<array{name: string, label: string, about: string, settings: list<array{name: string, label: string, type: string, options?: array<string, string>, default?: string}>}>
     */
    public static function forBuilder(): array
    {
        $levels = ['' => 'Any level', ...Club::LEVELS];
        $settings = [
            'contact-form' => [['name' => 'id', 'label' => 'Which form', 'type' => 'select', 'options' => ContactForm::ordered()->pluck('name', 'key')->all(), 'default' => ContactForm::MAIN]],
            'venue-finder' => [['name' => 'level', 'label' => 'Level', 'type' => 'select', 'options' => $levels, 'default' => '']],
            'coach-finder' => [['name' => 'level', 'label' => 'Level', 'type' => 'select', 'options' => $levels, 'default' => '']],
            'location-stats' => [['name' => 'suburb', 'label' => 'Suburb', 'type' => 'text', 'default' => 'Briar Hill']],
            'venue-card' => [['name' => 'id', 'label' => 'Venue (its address name or V-number)', 'type' => 'text', 'default' => '']],
            'related' => [['name' => 'tag', 'label' => 'Topic', 'type' => 'select', 'options' => rescue(fn () => ArticleTag::orderBy('name')->pluck('name', 'slug')->all(), [], report: false), 'default' => '']],
        ];

        $features = [];
        foreach ($settings as $name => $fields) {
            if (! Shortcodes::isOn($name)) {
                continue;
            }
            $code = Shortcodes::ALL[$name];
            $features[] = ['name' => $name, 'label' => $code['label'], 'about' => $code['about'], 'settings' => $fields];
        }

        return $features;
    }
}
