<?php

namespace Melasistema\MelaCms\Site;

/**
 * One problem mela:check found: what (a code that stays the same between
 * versions), how bad, where (a file of the project or a record), and the
 * recipe that fixes it.
 *
 * An error is in the structure of the site, which a developer fixes. A
 * warning is in the content, which an editor may fix in the panel.
 */
final readonly class Finding
{
    public const string ERROR = 'error';

    public const string WARNING = 'warning';

    public function __construct(
        public string $code,
        public string $level,
        public string $place,
        public string $message,
        public ?string $recipe = null,
    ) {}

    public static function error(string $code, string $place, string $message, ?string $recipe = null): self
    {
        return new self($code, self::ERROR, $place, $message, $recipe);
    }

    public static function warning(string $code, string $place, string $message, ?string $recipe = null): self
    {
        return new self($code, self::WARNING, $place, $message, $recipe);
    }

    /**
     * A section of a guide of the core, where a site reads it: `entity.md#7-sitemap`.
     */
    public static function guide(string $section): string
    {
        return 'vendor/melasistema/mela-cms/docs/'.$section;
    }

    /**
     * @return array{code: string, level: string, place: string, message: string, recipe: string|null}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'level' => $this->level,
            'place' => $this->place,
            'message' => $this->message,
            'recipe' => $this->recipe,
        ];
    }
}
