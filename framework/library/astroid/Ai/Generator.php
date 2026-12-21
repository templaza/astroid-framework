<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Ai;

defined('_JEXEC') or die;

/**
 * Makes a page from a description, in two steps the editor controls: an outline of the page
 * first, then its sections one request at a time. A request for one section is short, so it
 * fits the time a shared host gives a script, and the builder can show the page as it grows.
 *
 * Nothing is saved here: a section is returned as layout data and the builder puts it into the
 * draft of the layout, where it can be undone like any other change.
 */
class Generator
{
    public const MAX_REQUEST = 4000;

    protected Provider $provider;

    protected Catalog $catalog;

    protected Validator $validator;

    protected Composer $composer;

    /** What the plugins say about the owner of the site, at the end of every request. */
    protected string $about = '';

    /**
     * @param callable $html     Cleans the HTML of an editor field: string in, string out
     * @param string   $context  Lines about the owner of the site (Extension::context)
     */
    public function __construct(Provider $provider, Catalog $catalog, callable $html, string $context = '')
    {
        if ($catalog->isEmpty()) {
            throw new AiException('ASTROID_AI_ERROR_NO_WIDGETS', 503);
        }
        $this->provider  = $provider;
        $this->catalog   = $catalog;
        $this->validator = new Validator($catalog, $html);
        $this->composer  = new Composer($catalog);
        $this->about     = Prompt::about($context);
    }

    /**
     * @return array  sections ([['name', 'brief'], …]) and usage
     */
    public function outline(string $request, string $language): array
    {
        $answer = $this->provider->ask(Prompt::instructions(), Prompt::reference($this->catalog), Prompt::outline(self::request($request), self::language($language)) . $this->about, Schema::outline());

        return ['sections' => $this->validator->outline($answer['data']), 'model' => $answer['model'], 'usage' => $answer['usage']];
    }

    /**
     * Build one section of an outline, or, without an outline, the one section the request asks for.
     *
     * @param array $outline  [['name' => string, 'brief' => string], …] as the editor left it
     *
     * @return array  section (layout data), dropped (how many parts of the answer were left out) and usage
     */
    public function section(string $request, string $language, array $outline = [], int $index = 0): array
    {
        $outline = $outline ? $this->validator->outline(['sections' => $outline]) : [];
        if ($outline && !isset($outline[$index])) {
            throw new AiException('ASTROID_AI_ERROR_NO_SECTION', 400);
        }
        $ask = $outline
            ? Prompt::section(self::request($request), self::language($language), $outline, $index)
            : Prompt::single(self::request($request), self::language($language));
        $answer = $this->provider->ask(Prompt::instructions(), Prompt::reference($this->catalog), $ask . $this->about, Schema::section($this->catalog->types()));
        $clean  = $this->validator->section($answer['data']);

        return [
            'section' => $this->composer->section($clean, $outline ? $outline[$index]['name'] : 'Astroid Section'),
            'dropped' => $this->validator->dropped,
            'model'   => $answer['model'],
            'usage'   => $answer['usage'],
        ];
    }

    protected static function request(string $request): string
    {
        $request = trim(mb_substr($request, 0, self::MAX_REQUEST));
        if ($request === '') {
            throw new AiException('ASTROID_AI_ERROR_EMPTY', 400);
        }

        return $request;
    }

    protected static function language(string $language): string
    {
        $language = trim(preg_replace('/[^\p{L}\p{N} ()_-]+/u', ' ', $language));

        return $language !== '' ? mb_substr($language, 0, 60) : 'English';
    }
}
