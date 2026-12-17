<?php

/**
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation; under version 2
 * of the License (non-upgradable).
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 31 Milk St # 960789 Boston, MA 02196 USA.
 *
 * Copyright (c) 2026 (original work) Open Assessment Technologies SA;
 */

declare(strict_types=1);

namespace oat\taoQtiTest\test\unit\model\Infrastructure;

use oat\tao\model\featureFlag\FeatureFlagChecker;
use oat\taoQtiTest\model\Container\TestQtiServiceProvider;
use oat\taoQtiTest\model\Domain\Model\ItemResponse;
use oat\taoQtiTest\model\Domain\Model\ItemResponseRepositoryInterface;
use oat\taoQtiTest\models\classes\runner\QtiRunnerInvalidResponsesException;
use oat\taoQtiTest\models\runner\config\RunnerConfig;
use oat\taoQtiTest\models\runner\QtiRunnerService;
use oat\taoQtiTest\models\runner\QtiRunnerServiceContext;
use PHPUnit\Framework\TestCase;
use qtism\common\datatypes\QtiDirectedPair;
use qtism\common\datatypes\QtiIdentifier;
use qtism\common\enums\BaseType;
use qtism\common\enums\Cardinality;
use qtism\data\ExtendedAssessmentItemRef;
use qtism\data\NavigationMode;
use qtism\data\SubmissionMode;
use qtism\data\state\AssociationValidityConstraint;
use qtism\data\state\OutcomeDeclaration;
use qtism\data\state\OutcomeDeclarationCollection;
use qtism\data\state\ResponseDeclaration;
use qtism\data\state\ResponseDeclarationCollection;
use qtism\data\state\ResponseValidityConstraint;
use qtism\data\state\ResponseValidityConstraintCollection;
use qtism\data\storage\php\PhpDocument;
use qtism\runtime\common\MultipleContainer;
use qtism\runtime\common\ResponseVariable;
use qtism\runtime\common\State;
use qtism\runtime\tests\AssessmentItemSession;
use qtism\runtime\tests\AssessmentTestSession;
use qtism\runtime\tests\Route;
use qtism\runtime\tests\RouteItem;
use qtism\runtime\tests\RouteItemSessionControl;
use qtism\runtime\tests\SessionManager;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

class GraphicGapMatchResponseValidationTest extends TestCase
{
    /**
     * @dataProvider associationResponses
     */
    public function testSaveUsesGraphicGapMatchLimitsOnPhpCompiledItems(
        array $pairs,
        bool $reject,
        array $options = [],
    ): void {
        $invalidChoice = $options['invalidChoice'] ?? false;
        $item = $this->loadPhpCompiledItem($invalidChoice);
        $itemSession = new AssessmentItemSession(
            $item,
            new SessionManager(),
            NavigationMode::LINEAR,
            $options['submissionMode'] ?? SubmissionMode::INDIVIDUAL
        );
        $control = $itemSession->getItemSessionControl();
        $control->setValidateResponses($options['validateResponses'] ?? true);
        $control->setAllowSkipping($options['allowSkipping'] ?? true);
        foreach ($item->getResponseDeclarations() as $declaration) {
            $itemSession->setVariable(ResponseVariable::createFromDataModel($declaration));
        }

        $routeItem = $this->createMock(RouteItem::class);
        $routeItem->method('getItemSessionControl')->willReturn(new RouteItemSessionControl($control, $item));
        $route = $this->createMock(Route::class);
        $route->method('current')->willReturn($routeItem);
        $testSession = $this->createMock(AssessmentTestSession::class);
        $testSession->method('getCurrentAssessmentItemSession')->willReturn($itemSession);
        $testSession->method('getRoute')->willReturn($route);
        $context = $this->createMock(QtiRunnerServiceContext::class);
        $context->method('getCurrentAssessmentItemRef')->willReturn($item);
        $context->method('getTestSession')->willReturn($testSession);

        $value = new MultipleContainer(BaseType::DIRECTED_PAIR);
        foreach ($pairs as [$image, $hotspot]) {
            $value[] = new QtiDirectedPair($image, $hotspot);
        }
        $responses = new State();
        $responses->setVariable(
            new ResponseVariable('RESPONSE', Cardinality::MULTIPLE, BaseType::DIRECTED_PAIR, $value)
        );

        $itemData = $this->itemData(
            $options['imageMax'] ?? 1,
            $options['hotspotMax'] ?? 1
        );
        if ($invalidChoice) {
            $choiceValue = new MultipleContainer(BaseType::IDENTIFIER, [new QtiIdentifier('unknown_choice')]);
            $responses->setVariable(
                new ResponseVariable('CHOICE_RESPONSE', Cardinality::MULTIPLE, BaseType::IDENTIFIER, $choiceValue)
            );
            $itemData['data']['body']['elements'][] = [
                'qtiClass' => 'choiceInteraction',
                'attributes' => ['responseIdentifier' => 'CHOICE_RESPONSE'],
                'choices' => [['identifier' => 'known_choice']],
            ];
        }

        $runner = $this->createMock(QtiRunnerService::class);
        $runner->method('getTestConfig')->willReturn($this->createMock(RunnerConfig::class));
        $runner->method('getItemHref')->willReturn($item->getHref());
        $runner->method('parsesItemResponse')->willReturn($responses);
        $runner->method('getItemData')->willReturn($itemData);
        $runner->expects($reject ? $this->never() : $this->once())
            ->method('storeItemResponse')
            ->with($context, $item->getHref(), $responses);

        $flags = $this->createMock(FeatureFlagChecker::class);
        $flags->method('isEnabled')->with('FEATURE_FLAG_RESPONSE_VALIDATOR')->willReturn($options['flag'] ?? true);
        $container = new ContainerBuilder();
        $loader = new PhpFileLoader($container, new FileLocator(__DIR__));
        $instanceof = [];
        (new TestQtiServiceProvider())(
            new ContainerConfigurator($container, $loader, $instanceof, __DIR__, __FILE__)
        );
        $container->set(QtiRunnerService::SERVICE_ID, $runner);
        $container->set(FeatureFlagChecker::class, $flags);
        $repository = $container->get(ItemResponseRepositoryInterface::class);

        if ($reject) {
            $this->expectException(QtiRunnerInvalidResponsesException::class);
        }
        if ($invalidChoice) {
            $this->expectExceptionMessage('Invalid choice identifiers: [unknown_choice]');
        }

        $repository->save(new ItemResponse($item->getIdentifier(), null, $pairs, null), $context);
    }

    public function associationResponses(): array
    {
        $imageOverflow = [['image_1', 'hotspot_1'], ['image_1', 'hotspot_2']];
        $hotspotOverflow = [['image_1', 'hotspot_1'], ['image_2', 'hotspot_1']];

        return [
            'image over its limit' => [$imageOverflow, true],
            'hotspot over its limit' => [$hotspotOverflow, true],
            'both within their limits' => [[['image_1', 'hotspot_1'], ['image_2', 'hotspot_2']], false],
            'unlimited image and unmet minimum' => [$imageOverflow, false, ['imageMax' => 0]],
            'unlimited hotspot' => [$hotspotOverflow, false, ['hotspotMax' => 0]],
            'image over its limit with unlimited hotspot' => [$imageOverflow, true, ['hotspotMax' => 0]],
            'hotspot over its limit with unlimited image' => [$hotspotOverflow, true, ['imageMax' => 0]],
            'image at its limit of two' => [$imageOverflow, false, ['imageMax' => 2]],
            'image over its limit of two' => [[...$imageOverflow, ['image_1', 'hotspot_3']], true, ['imageMax' => 2]],
            'legacy pair order' => [[['hotspot_1', 'image_1'], ['hotspot_2', 'image_1']], true],
            'validation disabled' => [$imageOverflow, false, ['validateResponses' => false]],
            'Choice still rejects unknown identifiers with QTI constraints disabled' => [
                $imageOverflow,
                true,
                ['validateResponses' => false, 'invalidChoice' => true],
            ],
            'validation forced when skipping is disabled' => [
                $imageOverflow,
                true,
                ['validateResponses' => false, 'allowSkipping' => false],
            ],
            'simultaneous submission' => [$imageOverflow, false, ['submissionMode' => SubmissionMode::SIMULTANEOUS]],
            'feature flag disabled' => [$imageOverflow, false, ['flag' => false]],
        ];
    }

    private function loadPhpCompiledItem(bool $includeChoice): ExtendedAssessmentItemRef
    {
        $item = new ExtendedAssessmentItemRef('item-1', 'item.json');
        $declarations = new ResponseDeclarationCollection([
            new ResponseDeclaration('RESPONSE', BaseType::DIRECTED_PAIR, Cardinality::MULTIPLE),
        ]);
        if ($includeChoice) {
            $declarations[] = new ResponseDeclaration('CHOICE_RESPONSE', BaseType::IDENTIFIER, Cardinality::MULTIPLE);
        }
        $item->setResponseDeclarations($declarations);
        $item->setOutcomeDeclarations(new OutcomeDeclarationCollection([new OutcomeDeclaration('SCORE')]));
        $constraint = new ResponseValidityConstraint('RESPONSE', 0, 0);
        $constraint->addAssociationValidityConstraint(new AssociationValidityConstraint('image_1', 0, 1));
        $constraint->addAssociationValidityConstraint(new AssociationValidityConstraint('image_2', 0, 1));
        $item->setResponseValidityConstraints(new ResponseValidityConstraintCollection([$constraint]));

        $document = new PhpDocument();
        $document->setDocumentComponent($item);
        $compiled = new PhpDocument();
        $compiled->loadFromString($document->saveToString());

        return $compiled->getDocumentComponent();
    }

    private function itemData(int $imageMax, int $hotspotMax): array
    {
        $interaction = [
            'qtiClass' => 'graphicGapMatchInteraction',
            'attributes' => ['responseIdentifier' => 'RESPONSE', 'maxAssociations' => '0'],
            'gapImgs' => [
                ['qtiClass' => 'gapImg', 'identifier' => 'image_1', 'attributes' => ['matchMax' => (string) $imageMax]],
                [
                    'qtiClass' => 'gapImg',
                    'identifier' => 'image_2',
                    'attributes' => ['matchMax' => '1', 'matchMin' => '1'],
                ],
            ],
            'choices' => [
                [
                    'qtiClass' => 'associableHotspot',
                    'identifier' => 'hotspot_1',
                    'attributes' => ['matchMax' => $hotspotMax],
                ],
                ['qtiClass' => 'associableHotspot', 'identifier' => 'hotspot_2', 'attributes' => ['matchMax' => 1]],
                ['qtiClass' => 'associableHotspot', 'identifier' => 'hotspot_3', 'attributes' => ['matchMax' => 1]],
            ],
        ];

        return ['data' => ['body' => ['elements' => [$interaction]]]];
    }
}
