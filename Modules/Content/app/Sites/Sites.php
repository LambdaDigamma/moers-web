<?php

namespace Modules\Content\Sites;

use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Support\YamlFile;

/**
 * The sites from `resources/sites.yaml`. The first one is the default site, where origin entries
 * live; the others hold localizations.
 */
final class Sites
{
    /**
     * @var array<string, Site>|null
     */
    private ?array $sites = null;

    public function __construct(private readonly string $path) {}

    /**
     * @return array<string, Site>
     */
    public function all(): array
    {
        return $this->sites ??= $this->load();
    }

    public function default(): Site
    {
        $sites = $this->all();

        return $sites[array_key_first($sites)];
    }

    public function has(string $handle): bool
    {
        return array_key_exists($handle, $this->all());
    }

    public function get(string $handle): Site
    {
        return $this->all()[$handle] ?? throw new InvalidContentDefinition("There is no site '{$handle}'.");
    }

    /**
     * Picks the site for an `Accept-Language` header: the best weighted language that matches a
     * site's locale or language, or the default site.
     */
    public function fromLanguage(?string $acceptLanguage): Site
    {
        foreach ($this->languagesByPreference($acceptLanguage ?? '') as $language) {
            foreach ($this->all() as $site) {
                if (strcasecmp(str_replace('_', '-', $site->locale), $language) === 0) {
                    return $site;
                }
            }

            $primary = strtolower(explode('-', $language)[0]);

            foreach ($this->all() as $site) {
                if ($site->lang === $primary) {
                    return $site;
                }
            }
        }

        return $this->default();
    }

    /**
     * @return list<string>
     */
    private function languagesByPreference(string $header): array
    {
        $languages = [];

        foreach (explode(',', $header) as $position => $part) {
            $segments = array_map('trim', explode(';', $part));
            $tag = str_replace('_', '-', $segments[0]);

            if ($tag === '' || $tag === '*' || preg_match('/^[A-Za-z]{1,8}(-[A-Za-z0-9]{1,8})*$/D', $tag) !== 1) {
                continue;
            }

            $quality = 1.0;

            foreach (array_slice($segments, 1) as $parameter) {
                if (preg_match('/^q=([0-9.]+)$/iD', $parameter, $matches) === 1) {
                    $quality = (float) $matches[1];
                }
            }

            if ($quality > 0) {
                $languages[] = ['tag' => $tag, 'quality' => $quality, 'position' => $position];
            }
        }

        usort($languages, fn (array $a, array $b): int => [$b['quality'], $a['position']] <=> [$a['quality'], $b['position']]);

        return array_column($languages, 'tag');
    }

    /**
     * @return array<string, Site>
     */
    private function load(): array
    {
        $definition = YamlFile::read($this->path);

        if ($definition === []) {
            throw InvalidContentDefinition::at($this->path, 'Define at least one site.');
        }

        $sites = [];

        foreach ($definition as $handle => $site) {
            $context = $this->path.'.'.$handle;
            YamlFile::assertHandle($handle, $context);
            YamlFile::assertMap($site, $context);
            YamlFile::assertKeys($site, ['name', 'url', 'locale', 'lang'], $context);

            $locale = YamlFile::assertText($site['locale'] ?? null, $context.'.locale');

            $sites[$handle] = new Site(
                handle: $handle,
                name: YamlFile::assertText($site['name'] ?? $handle, $context.'.name'),
                locale: $locale,
                lang: YamlFile::assertText($site['lang'] ?? strtolower(explode('_', str_replace('-', '_', $locale))[0]), $context.'.lang'),
            );
        }

        return $sites;
    }
}
