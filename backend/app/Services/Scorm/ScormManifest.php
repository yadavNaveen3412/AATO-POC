<?php

namespace App\Services\Scorm;

use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;

/**
 * Reads imsmanifest.xml — the SCORM equivalent of cmi5.xml.
 *
 * Written namespace-tolerantly on purpose. A SCORM manifest declares its
 * elements across at least three namespaces, the URIs differ between 1.2 and
 * every edition of 2004, and authoring tools disagree about which prefix means
 * what. Binding to a namespace URI is how a parser ends up working for the one
 * package it was written against and silently failing for the next.
 *
 * So elements are matched on LOCAL NAME across every namespace the document
 * declares. Uglier, and it reads every manifest that has come through.
 */
class ScormManifest
{
    /**
     * @return array{
     *   version: string,
     *   entry_path: string,
     *   title: string|null,
     *   identifier: string|null,
     *   mastery_score: float|null,
     *   outline: array|null,
     *   sco_count: int
     * }
     */
    public static function parse(string $xml): array
    {
        $manifest = @simplexml_load_string($xml);

        if ($manifest === false) {
            throw new RuntimeException('imsmanifest.xml is not readable as XML.');
        }

        $resources = self::resources($manifest);
        $organization = self::defaultOrganization($manifest);

        $entry = self::entryPath($organization, $resources, $manifest);

        if ($entry === null) {
            throw new RuntimeException(
                'imsmanifest.xml names no launchable resource. The organization has no item pointing at '
                .'a resource with an href, so there is nothing to open.'
            );
        }

        $outline = self::outline($organization, $resources);

        return [
            'version' => self::version($manifest),
            'entry_path' => $entry,
            'title' => self::text(self::first($organization, 'title'))
                ?? self::text(self::first($manifest, 'title')),
            'identifier' => (string) ($manifest['identifier'] ?? '') ?: null,
            'mastery_score' => self::masteryScore($organization),
            'outline' => $outline,
            'sco_count' => self::scoCount($resources),
        ];
    }

    /**
     * Which SCORM this is.
     *
     * The runtime differs enough between the two that guessing is not an
     * option: 1.2 content calls LMSInitialize on a window.API, 2004 content
     * calls Initialize on a window.API_1484_11, and neither recognises the
     * other's object. The player has to be told which to expose before the
     * content loads.
     */
    private static function version(SimpleXMLElement $manifest): string
    {
        $declared = strtolower(self::text(self::first($manifest, 'schemaversion')) ?? '');

        if ($declared !== '') {
            if (str_contains($declared, '1.2')) {
                return '1.2';
            }

            if (str_contains($declared, '2004') || str_contains($declared, 'cam 1.3')) {
                return '2004';
            }
        }

        // No usable schemaversion. The namespace URIs are the next best
        // evidence: adlcp_rootv1p2 is 1.2, adlcp_v1p3 is 2004.
        $namespaces = implode(' ', $manifest->getNamespaces(true));

        return str_contains($namespaces, 'adlcp_v1p3') || str_contains($namespaces, 'imsss')
            ? '2004'
            : '1.2';
    }

    /** @return array<string, string> identifier => href */
    private static function resources(SimpleXMLElement $manifest): array
    {
        $map = [];

        foreach (self::all($manifest, 'resources') as $group) {
            foreach (self::all($group, 'resource') as $resource) {
                $id = (string) ($resource['identifier'] ?? '');
                $href = (string) ($resource['href'] ?? '');

                if ($id !== '' && $href !== '') {
                    $map[$id] = $href;
                }
            }
        }

        return $map;
    }

    private static function defaultOrganization(SimpleXMLElement $manifest): ?SimpleXMLElement
    {
        $groups = self::all($manifest, 'organizations');
        $group = $groups[0] ?? null;

        if ($group === null) {
            return null;
        }

        $wanted = (string) ($group['default'] ?? '');
        $organizations = self::all($group, 'organization');

        foreach ($organizations as $organization) {
            if ($wanted !== '' && (string) ($organization['identifier'] ?? '') === $wanted) {
                return $organization;
            }
        }

        return $organizations[0] ?? null;
    }

    /**
     * The file the learner's browser opens.
     *
     * Taken from the first item in the default organization that points at a
     * resource with an href — which is what a conformant LMS launches — and
     * only falling back to the first resource in the package when the
     * organization names none.
     *
     * @param  array<string, string>  $resources
     */
    private static function entryPath(
        ?SimpleXMLElement $organization,
        array $resources,
        SimpleXMLElement $manifest,
    ): ?string {
        if ($organization !== null) {
            foreach (self::items($organization) as $item) {
                $ref = (string) ($item['identifierref'] ?? '');

                if ($ref !== '' && isset($resources[$ref])) {
                    return ltrim($resources[$ref], '/');
                }
            }
        }

        $first = reset($resources);

        return $first === false ? null : ltrim($first, '/');
    }

    /**
     * The course structure, from the organization's items.
     *
     * SCORM is the only one of the three formats that states its own structure
     * in the manifest, with titles the author wrote — Rise has to be read out
     * of its runtime data and Storyline out of its player data. Emitted in the
     * same shape as those so nothing downstream has to know the difference.
     *
     * @param  array<string, string>  $resources
     */
    private static function outline(?SimpleXMLElement $organization, array $resources): ?array
    {
        if ($organization === null) {
            return null;
        }

        $lessons = [];
        $blocks = 0;

        foreach (self::all($organization, 'item') as $index => $item) {
            $children = self::all($item, 'item');

            $entries = $children === []
                // A flat organization: the item IS the lesson and holds itself.
                ? [self::block(0, $item, $resources)]
                : array_map(
                    fn ($child, $position) => self::block($position, $child, $resources),
                    $children,
                    array_keys($children),
                );

            $blocks += count($entries);

            $lessons[] = [
                'index' => $index,
                'id' => (string) ($item['identifier'] ?? '') ?: null,
                'title' => self::text(self::first($item, 'title')) ?? 'Item '.($index + 1),
                'type' => 'blocks',
                'blocks' => $entries,
            ];
        }

        return $lessons === [] ? null : [
            'lessons' => $lessons,
            'blocks' => $blocks,
            'knowledge_checks' => 0,
            'source' => 'imsmanifest.xml',
        ];
    }

    /** @param  array<string, string>  $resources */
    private static function block(int $position, SimpleXMLElement $item, array $resources): array
    {
        $ref = (string) ($item['identifierref'] ?? '');
        $title = self::text(self::first($item, 'title'));

        return [
            'index' => $position,
            'id' => (string) ($item['identifier'] ?? '') ?: null,
            'title' => $title,
            'label' => $title ?? 'Item '.($position + 1),
            'family' => 'sco',
            'type' => 'sco',
            'variant' => null,

            /*
            | SCORM says nothing about whether an item is a question. Questions
            | arrive at runtime as cmi.interactions entries, so they are
            | discovered from the data model rather than declared here — the
            | opposite of Rise, which declares them and reports nothing.
            */
            'is_question' => false,
            'href' => $ref !== '' ? ($resources[$ref] ?? null) : null,
        ];
    }

    /**
     * The pass mark the package declares.
     *
     * 1.2 writes a percentage on the item as adlcp:masteryscore; 2004 writes a
     * fraction in sequencing as minNormalizedMeasure. Normalised to a fraction
     * here so the rest of the application never has to know which it read.
     */
    private static function masteryScore(?SimpleXMLElement $organization): ?float
    {
        if ($organization === null) {
            return null;
        }

        foreach (self::items($organization) as $item) {
            $legacy = self::text(self::first($item, 'masteryscore'));

            if ($legacy !== null && is_numeric($legacy)) {
                $value = (float) $legacy;

                // 1.2 states it as a percentage, but not everyone does.
                return $value > 1 ? round($value / 100, 4) : $value;
            }

            $modern = self::text(self::first($item, 'minNormalizedMeasure'));

            if ($modern !== null && is_numeric($modern)) {
                return (float) $modern;
            }
        }

        return null;
    }

    /** @param  array<string, string>  $resources */
    private static function scoCount(array $resources): int
    {
        return count($resources);
    }

    /**
     * Every item in the organization, nested ones included, in document order.
     *
     * @return list<SimpleXMLElement>
     */
    private static function items(SimpleXMLElement $node): array
    {
        $found = [];

        foreach (self::all($node, 'item') as $item) {
            $found[] = $item;

            foreach (self::items($item) as $child) {
                $found[] = $child;
            }
        }

        return $found;
    }

    /* ------------------------------------------------ namespace-blind access */

    /**
     * Children with this local name, in any namespace.
     *
     * XPath rather than walking children() per namespace. The obvious version
     * of this asks for children with no namespace and then again for each
     * declared one — and returns everything in the document's DEFAULT namespace
     * twice, because those two questions have the same answer. A two-item
     * organization came back as four.
     *
     * local-name() ignores namespaces entirely, which is what was wanted all
     * along, and cannot double-count.
     *
     * @return list<SimpleXMLElement>
     */
    private static function all(SimpleXMLElement $node, string $name): array
    {
        // Element names in a manifest are fixed by the specification, so this
        // is never interpolating anything a package controls.
        $found = $node->xpath("./*[local-name()='{$name}']");

        return is_array($found) ? array_values($found) : [];
    }

    private static function first(SimpleXMLElement $node, string $name): ?SimpleXMLElement
    {
        return self::all($node, $name)[0] ?? null;
    }

    private static function text(?SimpleXMLElement $node): ?string
    {
        if ($node === null) {
            return null;
        }

        $text = trim((string) $node);

        return $text === '' ? null : Str::limit(preg_replace('/\s+/u', ' ', $text) ?? $text, 250);
    }
}
