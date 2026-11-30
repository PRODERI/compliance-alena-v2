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
 * Puede tener videos guía (archivos .mp4 de public/videos/guias): el asistente los recomienda con un marcador
 * [[video:nombre]] y el chat lo muestra como reproductor.
 *
 * @property string|null $permission
 * @property list<array{title?: string|null, path?: string|null}>|null $videos
 */
#[Fillable(['title', 'body', 'videos', 'permission', 'sort_order', 'is_active'])]
class Section extends Model
{
    protected $table = 'assistant_sections';

    protected function casts(): array
    {
        return ['videos' => 'array', 'sort_order' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return Collection<int, self> */
    public static function visibleTo(User $user): Collection
    {
        return self::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn (self $section) => blank($section->permission) || rescue(fn () => $user->can((string) $section->permission), false, report: false))
            ->values();
    }

    /**
     * Videos guía válidos de la sección, por su nombre de marcador. La miniatura es el .jpg del mismo nombre, si existe.
     *
     * @return array<string, array{title: string, url: string, poster: string|null}>
     */
    public function guideVideos(): array
    {
        return collect($this->videos ?? [])
            ->filter(fn (array $video) => filled($video['title'] ?? null) && self::isVideoPath((string) ($video['path'] ?? '')))
            ->mapWithKeys(function (array $video) {
                $path = (string) $video['path'];
                $poster = substr($path, 0, -4).'.jpg';

                return [self::videoKey($path) => [
                    'title' => trim((string) $video['title']),
                    'url' => asset($path),
                    'poster' => is_file(public_path($poster)) ? asset($poster) : null,
                ]];
            })
            ->all();
    }

    /**
     * Videos guía de las secciones que puede ver esta persona.
     *
     * @return array<string, array{title: string, url: string, poster: string|null}>
     */
    public static function guideVideosFor(User $user): array
    {
        return self::visibleTo($user)->flatMap(fn (self $section) => $section->guideVideos())->all();
    }

    /**
     * Archivos .mp4 de la carpeta de videos guía, para elegirlos en el manual.
     *
     * @return array<string, string>
     */
    public static function videoOptions(): array
    {
        $dir = trim((string) config('assistant.videos_path'), '/');

        return collect(glob(public_path($dir.'/*.mp4')) ?: [])
            ->map(fn (string $file) => $dir.'/'.basename($file))
            ->filter(fn (string $path) => self::isVideoPath($path))
            ->sort()
            ->mapWithKeys(fn (string $path) => [$path => basename($path)])
            ->all();
    }

    /** Solo archivos .mp4 que existen en la carpeta de videos guía, sin rutas raras. */
    public static function isVideoPath(string $path): bool
    {
        $dir = preg_quote(trim((string) config('assistant.videos_path'), '/'), '#');

        return preg_match('#^'.$dir.'/[A-Za-z0-9][A-Za-z0-9._-]*\.mp4$#', $path) === 1 && is_file(public_path($path));
    }

    public static function videoKey(string $path): string
    {
        return pathinfo($path, PATHINFO_FILENAME);
    }

    /** Quita los marcadores de video de un texto (por ejemplo, al copiar la respuesta a un ticket). */
    public static function withoutVideoMarkers(string $text): string
    {
        return trim((string) preg_replace('/[ \t]*\[\[video:[A-Za-z0-9._-]+\]\][ \t]*\n?/', '', $text));
    }
}
