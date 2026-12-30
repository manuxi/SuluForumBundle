<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Service;

use Sulu\Component\Webspace\Analyzer\Attributes\RequestAttributes;
use Symfony\Component\HttpFoundation\Request;

/**
 * Finds the webspace and the language of the current request. Categories belong to one webspace and one language.
 */
class ScopeResolver
{
    public function __construct(private readonly ?string $defaultWebspace = null)
    {
    }

    /**
     * @return array{0: ?string, 1: ?string} webspace key and locale; null means "do not filter"
     */
    public function resolve(Request $request): array
    {
        $webspace = $this->defaultWebspace;
        $locale = null;

        $attributes = $request->attributes->get('_sulu');
        if ($attributes instanceof RequestAttributes) {
            $webspaceObject = $attributes->getAttribute('webspace');
            if (\is_object($webspaceObject) && method_exists($webspaceObject, 'getKey')) {
                $webspace = (string) $webspaceObject->getKey();
            }
            $localization = $attributes->getAttribute('localization');
            if (\is_object($localization) && method_exists($localization, 'getLocale')) {
                $locale = (string) $localization->getLocale();
            }
        }

        return [$webspace, $locale];
    }
}
