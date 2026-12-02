<?php

declare(strict_types=1);

namespace App\Presentation\Accessory;

use App\Core\Runner\RunnerType;
use Contributte\Translation\Translator;
use Latte\Extension;

final class LatteExtension extends Extension
{
	public function __construct(
	    private readonly RunnerType $runner,
	    private readonly Translator $translator,
	    private readonly string $umamiScriptUrl = '',
	    private readonly string $umamiWebsiteId = '',
	) {
    }

	public function getFunctions(): array
	{
		return [
		    'runnerName' => fn(): string => $this->runner->value,
		    'runnerIconAsset' => $this->runner->faviconAsset(...),
		    'runnerImageAsset' => $this->runner->imageAsset(...),
		    'locale' => $this->translator->getLocale(...),
		    'locales' => fn(): array => $this->translator->getLocalesWhitelist() ?? [],
		    'tRoot' => fn(string $layout): string => __DIR__ . '/../' . $layout,
		    // null while UMAMI_SCRIPT_URL / UMAMI_WEBSITE_ID are not both set: no tracker
		    'umami' => fn(): ?array => '' !== $this->umamiScriptUrl && '' !== $this->umamiWebsiteId
		        ? [
		            'scriptUrl' => $this->umamiScriptUrl,
		            'websiteId' => $this->umamiWebsiteId,
		        ]
		        : null,
		    'ogLangForLocale' => fn(string $locale): string => match ($locale) {
		        'cs' => 'cs_CZ',
		        'en' => 'en_US',
		        'fr' => 'fr_FR',
		        default => $locale,
		    },
		];
	}
}
