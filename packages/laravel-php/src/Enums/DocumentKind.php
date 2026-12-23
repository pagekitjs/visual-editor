<?php

namespace PagekitStudio\Laravel\Enums;

enum DocumentKind: string
{
    case Page = 'page';
    case Email = 'email';
    case Form = 'form';
    case LessonLayout = 'lesson_layout';
    case SpaceHome = 'space_home';

    public function defaultChannel(): DocumentChannel
    {
        return match ($this) {
            self::Email => DocumentChannel::Email,
            self::Form => DocumentChannel::Form,
            self::Page, self::LessonLayout, self::SpaceHome => DocumentChannel::Web,
        };
    }

    public function defaultLayout(): string
    {
        return match ($this) {
            self::Email => 'email',
            self::Form => 'form',
            self::LessonLayout => 'member',
            self::SpaceHome => 'community',
            self::Page => 'page',
        };
    }
}
