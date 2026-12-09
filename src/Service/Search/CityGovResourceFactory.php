<?php

declare(strict_types=1);

namespace Atoolo\CityGov\Service\Search;

use Atoolo\CityGov\ChannelAttributes;
use Atoolo\Resource\DataBag;
use Atoolo\Resource\Resource;
use Atoolo\Resource\ResourceLanguage;
use Atoolo\Resource\ResourceLoader;
use Atoolo\Resource\ResourceLocation;
use Atoolo\Search\Service\Search\ResourceFactory;
use LogicException;
use Solarium\QueryType\Select\Result\Document;

class CityGovResourceFactory implements ResourceFactory
{
    public function __construct(
        private readonly ResourceLoader $resourceLoader,
        private readonly ChannelAttributes $channelAttributes,
    ) {}

    /**
     * Only accepts the alternative documents (`?cg_at_id=`) of the
     * citygov indexer. All other documents are left to the default
     * factories, which preserve query parameters such as `?date=`.
     */
    public function accept(Document $document, ResourceLanguage $lang): bool
    {
        if (!$this->channelAttributes->addAlternativeDocuments) {
            return false;
        }
        $url = $this->getUrl($document);
        if ($url === null) {
            return false;
        }
        $location = explode('?', $url)[0];
        if (!str_ends_with($location, '.php')) {
            return false;
        }
        return $this->getAlternativeTitleParam($url) !== null;
    }

    public function create(Document $document, ResourceLanguage $lang): Resource
    {
        $url = $this->getUrl($document);
        if ($url === null) {
            throw new LogicException('document should contain an url');
        }
        $url = explode('?', $url)[0];
        $location = ResourceLocation::of($url, $lang);
        $resource = $this->resourceLoader->load($location);

        if ($this->channelAttributes->addAlternativeDocuments) {
            $resource = $this->applyAlternativeTitle($resource, $document);
        }

        return $resource;
    }

    private function applyAlternativeTitle(
        Resource $resource,
        Document $document,
    ): Resource {
        $docUrl = $this->getUrl($document) ?? '';
        $atParam = $this->getAlternativeTitleParam($docUrl);
        if ($atParam === null) {
            return $resource;
        }

        $index = (int) $atParam;
        $alternativeNameList = $resource->data->getArray(
            'metadata.citygovProduct.alternativeNameList',
        );

        if (!isset($alternativeNameList[$index])) {
            return $resource;
        }

        $title = $alternativeNameList[$index];
        if (!is_string($title)) {
            return $resource;
        }

        $data = array_replace_recursive(
            $resource->data->get(),
            [
                'metadata' => ['headline' => $title],
                'base' => ['teaser' => ['headline' => $title]],
                'url' => $docUrl,
            ],
        );

        return new Resource(
            location: $resource->location,
            url: $resource->url,
            id: $resource->id,
            name: $resource->name,
            objectType: $resource->objectType,
            lang: $resource->lang,
            data: new DataBag($data),
        );
    }

    private function getAlternativeTitleParam(string $url): ?string
    {
        $queryString = parse_url($url, PHP_URL_QUERY);
        parse_str(is_string($queryString) ? $queryString : '', $queryParams);
        $atParam = $queryParams['cg_at_id'] ?? null;
        return is_string($atParam) ? $atParam : null;
    }

    private function getUrl(Document $document): ?string
    {
        return $document->getFields()['url'] ?? null;
    }
}
