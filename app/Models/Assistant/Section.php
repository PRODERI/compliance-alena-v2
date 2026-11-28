<?php

namespace App\Models\Assistant;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Sección del manual del asistente. Con `permission`, solo se le da al asistente cuando quien pregunta
 * tiene ese permiso; sin permiso, la ven todos.
 *
 * @property string|null $permission
 */
#[Fillable(['title', 'body', 'permission', 'sort_order', 'is_active'])]
class Section extends Model
{
    protected $table = 'assistant_sections';

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return Collection<int, self> */
    public static function visibleTo(User $user): Collection
    {
        return self::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn (self $section) => blank($section->permission) || rescue(fn () => $user->can((string) $section->permission), false, report: false))
            ->values();
    }
}
