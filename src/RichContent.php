<?php

namespace Melasistema\MelaCms;

use Illuminate\Support\HtmlString;
use Melasistema\MelaCms\RichText\Renderer;

/**
 * Turns what a rich text field saved into HTML that is safe to print: the
 * markup is sanitized, and the address of each image is read again from the
 * media disk, so it follows the site when its domain changes.
 *
 * In a view: @richtext($page->body), or with how wide the images of the text
 * are: @richtext($page->body, sizes: '(min-width: 1024px) 720px, 100vw')
 */
class RichContent
{
    /**
     * Whether a value is a rich text without content: nothing, or only empty
     * paragraphs, which is what the editor makes of a field left empty. An
     * image or a line is content.
     */
    public static function isEmpty(mixed $content): bool
    {
        return is_string($content)
            && blank(preg_replace('~</?p(\s[^>]*)?>|<br\s*/?>|&nbsp;|\x{A0}~iu', '', $content) ?? $content);
    }

    public static function html(?string $content, ?string $sizes = null): HtmlString
    {
        if (blank($content)) {
            return new HtmlString('');
        }

        return new HtmlString(
            Renderer::make($content)
                ->sizes($sizes)
                ->fileAttachmentsDisk(config('mela-cms.media.disk'))
                ->fileAttachmentsVisibility('public')
                ->toHtml(),
        );
    }
}
