<?php declare(strict_types=1);

namespace MoorlFoundation\Core\Service;

use MoorlFoundation\Core\Framework\DataAbstractionLayer\Field\DistanceField;
use MoorlFoundation\Core\System\EntityListingFeaturesSubscriberExtension;
use MoorlFoundation\Core\System\EntityListingInterface;
use Shopware\Core\Content\Cms\Aggregate\CmsSlot\CmsSlotEntity;
use Shopware\Core\Content\Product\Events\ProductListingResultEvent;
use Shopware\Core\Content\Product\Events\ProductSearchResultEvent;
use Shopware\Core\Content\Product\SalesChannel\Listing\ProductListingResult;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class EntitySearchService
{
    /**
     * @param EntityListingInterface[] $searchEntities
     */
    public function __construct(
        protected DefinitionInstanceRegistry $definitionInstanceRegistry,
        protected SystemConfigService $systemConfigService,
        protected EventDispatcherInterface $eventDispatcher,
        protected iterable $searchEntities
    )
    {
    }

    public function getEntityListing(Request $request, Context $context): ?EntityListingInterface
    {
        if ($request->attributes->get('_route') === "frontend.search.page") {
            $request->query->set('order', 'score');

            return null;
        }

        $slotIds = $request->query->get('slots');
        /* Unset immediately, because it's not compatible with product listing */
        $request->query->remove('slots');
        //$request->query->remove(EntityListingFeaturesSubscriberExtension::LIMIT_PARAM);

        $tab = $request->query->get('tab');
        if (!$slotIds && !$tab) {
            return null;
        }

        if ($tab) {
            foreach ($this->searchEntities as $searchEntity) {
                if ($searchEntity->getTitle() === $tab) {
                    $searchEntity->setSystemConfigService($this->systemConfigService);
                    return $searchEntity;
                }
            }
        }

        if (!$slotIds) {
            return null;
        }

        $slotRepository = $this->definitionInstanceRegistry->getRepository('cms_slot');
        $slotIds = explode('|', $slotIds);
        $criteria = new Criteria($slotIds);
        $criteria->setLimit(count($slotIds));
        /** @var CmsSlotEntity $slot */
        $slots = $slotRepository->search($criteria, $context)->getEntities();

        foreach ($this->searchEntities as $searchEntity) {
            foreach ($slots as $slot) {
                if ($searchEntity->getTitle() === $slot->getType()) {
                    return $searchEntity;
                }
            }
        }

        return null;
    }

    public function enrich(ProductListingResultEvent $event): void
    {
        $salesChannelContext = $event->getSalesChannelContext();
        if (!$this->systemConfigService->get('MoorlFoundation.config.advancedSearchActive', $salesChannelContext->getSalesChannelId())) {
            return;
        }

        $advancedSearchHideEmptyResults = $this->systemConfigService->get('MoorlFoundation.config.advancedSearchHideEmptyResults', $salesChannelContext->getSalesChannelId());

        $request = $event->getRequest();
        $search = $request->query->get('search');
        if (empty($search)) {
            return;
        }

        $result = $event->getResult();
        $context = $salesChannelContext->getContext();
        $moorlSearchResults = [];

        foreach ($this->searchEntities as $searchEntity) {
            $searchEntity->setSystemConfigService($this->systemConfigService);
            $searchEntity->setEvent($event);

            if (!$searchEntity->isActive()) {
                continue;
            }

            if ($searchEntity->inheritCriteria()) {
                if ($result->getTotal() === 0) {
                    continue;
                }

                $criteria = $result->getCriteria();
            } else {
                $criteria = new Criteria();
                $criteria->setLimit($searchEntity->getLimit());
                $criteria->setTotalCountMode(Criteria::TOTAL_COUNT_MODE_EXACT);
                $criteria->setTerm($searchEntity->getTerm($search));
            }

            $searchEntity->setEventDispatcher($this->eventDispatcher);
            $searchEntity->processCriteria($criteria);

            $criteria->setTitle($searchEntity->getTitle());

            $moorlSearchResult = DistanceField::withOrigin(
                $context,
                $criteria->getExtension(DistanceField::ORIGIN_EXTENSION),
                function () use ($searchEntity, $criteria, $salesChannelContext, $context) {
                    if ($repository = $searchEntity->getSalesChannelRepository()) {
                        return $repository->search($criteria, $salesChannelContext);
                    }

                    return $this->definitionInstanceRegistry->getRepository($searchEntity->getEntityName())
                        ->search($criteria, $context);
                }
            );

            if ($moorlSearchResult->getTotal() === 0 && $advancedSearchHideEmptyResults) {
                continue;
            }

            /** @var ProductListingResult $moorlSearchResult */
            $moorlSearchResult = ProductListingResult::createFrom($moorlSearchResult);
            if ($searchEntity->inheritCriteria() && $event instanceof ProductSearchResultEvent) {
                $moorlSearchResult->setAvailableSortings($result->getAvailableSortings());
                $moorlSearchResult->setSorting($result->getSorting());
            }

            $searchEntity->processSearchResult($moorlSearchResult);

            $moorlSearchResult->assign([
                'snippet' => $searchEntity->getSnippet(),
                'templatePath' => $searchEntity->getTemplatePath(),
                'elementConfig' => $searchEntity->getElementConfig(),
                'searchActive' => $searchEntity->getConfig('searchActive'),
                'suggestActive' => $searchEntity->getConfig('suggestActive'),
            ]);

            $moorlSearchResults[] = $moorlSearchResult;
        }

        $result->assign(['moorlSearchResults' => $moorlSearchResults]);
    }
}
