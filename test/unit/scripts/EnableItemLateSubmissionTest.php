<?php

declare(strict_types=1);

namespace oat\taoQtiTest\test\unit\scripts;

use core_kernel_classes_Class;
use core_kernel_classes_Property;
use core_kernel_classes_Resource;
use DOMDocument;
use oat\generis\model\data\Ontology;
use oat\oatbox\filesystem\File;
use oat\oatbox\reporting\Report;
use oat\oatbox\service\ServiceManager;
use oat\tao\model\TaoOntology;
use oat\taoDeliveryRdf\model\DeliveryAssemblyService;
use oat\taoQtiTest\scripts\cli\EnableItemLateSubmission;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use taoQtiTest_models_classes_QtiTestService as QtiTestService;

final class EnableItemLateSubmissionTest extends TestCase
{
    private const SOURCE = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <assessmentTest xmlns="http://www.imsglobal.org/xsd/imsqti_v2p2" identifier="test" title="Test">
          <timeLimits maxTime="120" allowLateSubmission="false"/>
          <testPart identifier="part" navigationMode="linear" submissionMode="individual">
            <timeLimits maxTime="90" allowLateSubmission="false"/>
            <assessmentSection identifier="section" title="Section" visible="true">
              <timeLimits maxTime="60" allowLateSubmission="false"/>
              <!-- Item reference settings -->
              <assessmentSection identifier="nested" title="Nested" visible="true">
                <assessmentItemRef identifier="max" href="items/shared.xml">
                  <itemSessionControl maxAttempts="2"/>
                  <timeLimits maxTime="12.5" allowLateSubmission="false"/>
                </assessmentItemRef>
                <assessmentItemRef identifier="min" href="items/shared.xml">
                  <timeLimits minTime="3"/>
                </assessmentItemRef>
                <assessmentItemRef identifier="enabled" href="items/enabled.xml">
                  <timeLimits maxTime="5" allowLateSubmission="1"/>
                </assessmentItemRef>
                <assessmentItemRef identifier="zero" href="items/zero.xml">
                  <timeLimits maxTime="0" allowLateSubmission="false"/>
                </assessmentItemRef>
                <assessmentItemRef identifier="untimed" href="items/untimed.xml"/>
              </assessmentSection>
            </assessmentSection>
          </testPart>
        </assessmentTest>
        XML;

    private EnableItemLateSubmission $script;
    private Ontology&MockObject $ontology;
    private core_kernel_classes_Class&MockObject $testClass;
    private core_kernel_classes_Class&MockObject $deliveryClass;
    private QtiTestService&MockObject $qtiTestService;

    protected function setUp(): void
    {
        $this->script = new EnableItemLateSubmission();
        $this->ontology = $this->createMock(Ontology::class);
        $this->testClass = $this->createMock(core_kernel_classes_Class::class);
        $this->deliveryClass = $this->createMock(core_kernel_classes_Class::class);
        $this->qtiTestService = $this->createMock(QtiTestService::class);

        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnMap([
            [Ontology::SERVICE_ID, $this->ontology],
            [QtiTestService::class, $this->qtiTestService],
        ]);
        $serviceManager = $this->createMock(ServiceManager::class);
        $serviceManager->method('getContainer')->willReturn($container);
        $this->script->setServiceLocator($serviceManager);

        $this->ontology->method('getClass')->willReturnMap([
            [TaoOntology::CLASS_URI_TEST, $this->testClass],
            [TaoOntology::CLASS_URI_ASSEMBLED_DELIVERY, $this->deliveryClass],
        ]);
    }

    public function testPublishedTestsUpdateOnlyTimedItemsAndCanBeProcessedAgain(): void
    {
        $published = $this->createTest('https://example.test/tao.rdf#published');
        $draft = $this->createTest('https://example.test/tao.rdf#draft');
        $this->testClass->expects(self::exactly(2))->method('getInstances')->with(true)->willReturn([
            $published->getUri() => $published,
            $draft->getUri() => $draft,
        ]);
        $originProperty = $this->configureDeliveryOrigins();
        $this->deliveryClass->expects(self::exactly(2))
            ->method('getInstancesPropertyValues')
            ->with($originProperty, [], ['recursive' => true, 'like' => false, 'distinct' => true])
            ->willReturn([$published, $published]);

        $storedXml = self::SOURCE;
        $file = $this->createMock(File::class);
        $file->method('read')->willReturnCallback(static function () use (&$storedXml): string {
            return $storedXml;
        });
        $file->expects(self::once())->method('update')->willReturnCallback(
            static function (string $contents) use (&$storedXml): bool {
                $storedXml = $contents;
                return true;
            }
        );
        $this->qtiTestService->expects(self::exactly(2))
            ->method('getExistingQtiTestFile')->with($published)->willReturn($file);

        $this->expectOutputString(str_repeat(sprintf("[1/1] Processing test %s\n", $published->getUri()), 2));
        $report = ($this->script)(['--published-only']);
        self::assertStringContainsString('Updated 2 item reference(s) in 1 test(s)', $report->getMessage());
        [$testReport] = $report->getChildren();
        self::assertSame(
            ['Updated item max (items/shared.xml).', 'Updated item min (items/shared.xml).'],
            array_map(static fn (Report $item): string => $item->getMessage(), $testReport->getChildren())
        );
        $expected = new DOMDocument();
        $expected->loadXML(str_replace(
            ['maxTime="12.5" allowLateSubmission="false"', 'minTime="3"'],
            ['maxTime="12.5" allowLateSubmission="true"', 'minTime="3" allowLateSubmission="true"'],
            self::SOURCE
        ));
        self::assertSame($expected->saveXML(), $storedXml);

        $report = ($this->script)(['--published-only']);
        self::assertStringContainsString('Updated 0 item reference(s)', $report->getMessage());
        self::assertFalse($report->hasChildren());
    }

    public function testDryRunPreviewsOnlyPublishedTestsWithoutWriting(): void
    {
        $published = $this->createTest('https://example.test/tao.rdf#published');
        $draft = $this->createTest('https://example.test/tao.rdf#draft');
        $this->testClass->method('getInstances')->willReturn([
            $published->getUri() => $published,
            $draft->getUri() => $draft,
        ]);
        $originProperty = $this->configureDeliveryOrigins();
        $this->deliveryClass->expects(self::once())
            ->method('getInstancesPropertyValues')
            ->with($originProperty, [], ['recursive' => true, 'like' => false, 'distinct' => true])
            ->willReturn([$published]);

        $file = $this->createMock(File::class);
        $file->expects(self::once())->method('read')->willReturn(self::SOURCE);
        $file->expects(self::never())->method('update');
        $this->qtiTestService->expects(self::once())->method('getExistingQtiTestFile')->with($published)
            ->willReturn($file);

        $this->expectOutputString(sprintf("[Dry run] [1/1] Processing test %s\n", $published->getUri()));
        $report = ($this->script)(['--published-only', '--dry-run']);
        self::assertStringContainsString('Would update 2 item reference(s) in 1 test(s)', $report->getMessage());
        self::assertFalse($report->contains(Report::TYPE_SUCCESS));
        [$testReport] = $report->getChildren();
        self::assertSame(
            ['Would update item max (items/shared.xml).', 'Would update item min (items/shared.xml).'],
            array_map(static fn (Report $item): string => $item->getMessage(), $testReport->getChildren())
        );
    }

    public function testSingleUnpublishedTestIsSkippedWhenBothOptionsAreUsed(): void
    {
        $test = $this->createTest(LOCAL_NAMESPACE . '#single');
        $this->testClass->expects(self::never())->method('getInstances');
        $this->ontology->expects(self::once())->method('getResource')->with($test->getUri())->willReturn($test);
        $originProperty = $this->configureDeliveryOrigins();
        $this->deliveryClass->expects(self::once())->method('getInstancesPropertyValues')->with(
            $originProperty,
            [DeliveryAssemblyService::PROPERTY_ORIGIN => $test->getUri()],
            ['recursive' => true, 'like' => false, 'distinct' => true]
        )->willReturn([]);
        $this->qtiTestService->expects(self::never())->method('getExistingQtiTestFile');

        $report = ($this->script)(['--test-id', 'single', '--published-only']);
        self::assertSame('No tests matched the requested scope.', $report->getMessage());
    }

    public function testSingleTestByUriCanBeUpdatedWithoutADelivery(): void
    {
        $test = $this->createTest('https://example.test/tao.rdf#single');
        $this->testClass->expects(self::never())->method('getInstances');
        $this->deliveryClass->expects(self::never())->method('getInstancesPropertyValues');
        $this->ontology->expects(self::once())->method('getResource')->with($test->getUri())->willReturn($test);
        $file = $this->createMock(File::class);
        $file->method('read')->willReturn(self::SOURCE);
        $file->expects(self::once())->method('update')->willReturn(true);
        $this->qtiTestService->expects(self::once())->method('getExistingQtiTestFile')->with($test)->willReturn($file);

        $this->expectOutputString(sprintf("[1/1] Processing test %s\n", $test->getUri()));
        $report = ($this->script)(['--test-id=' . $test->getUri()]);
        self::assertStringContainsString('Updated 2 item reference(s) in 1 test(s)', $report->getMessage());
        self::assertTrue($report->contains(Report::TYPE_SUCCESS));
    }

    public function testWriteFailureReportsEveryAffectedItemAndContinuesToNextTest(): void
    {
        $first = $this->createTest('https://example.test/tao.rdf#first');
        $second = $this->createTest('https://example.test/tao.rdf#second');
        $this->testClass->method('getInstances')->willReturn([
            $first->getUri() => $first,
            $second->getUri() => $second,
        ]);
        $failedFile = $this->createMock(File::class);
        $failedFile->method('read')->willReturn(self::SOURCE);
        $failedFile->expects(self::once())->method('update')->willReturn(false);
        $savedFile = $this->createMock(File::class);
        $savedFile->method('read')->willReturn(self::SOURCE);
        $savedFile->expects(self::once())->method('update')->willReturn(true);
        $this->qtiTestService->method('getExistingQtiTestFile')->willReturnMap([
            [$first, $failedFile],
            [$second, $savedFile],
        ]);

        $this->expectOutputString(sprintf(
            "[1/2] Processing test %s\n[2/2] Processing test %s\n",
            $first->getUri(),
            $second->getUri()
        ));
        $report = ($this->script)([]);
        self::assertSame(Report::TYPE_ERROR, $report->getType());
        self::assertStringContainsString('Updated 2 item reference(s) in 1 test(s)', $report->getMessage());
        [$failedTest, $savedTest] = $report->getChildren();
        self::assertCount(2, $failedTest->getChildren());
        [$maxError, $minError] = $failedTest->getChildren();
        self::assertSame(Report::TYPE_ERROR, $maxError->getType());
        self::assertStringContainsString('Could not update item max (items/shared.xml)', $maxError->getMessage());
        self::assertSame(Report::TYPE_ERROR, $minError->getType());
        self::assertStringContainsString('Could not update item min (items/shared.xml)', $minError->getMessage());
        self::assertTrue($savedTest->contains(Report::TYPE_SUCCESS));
    }

    public function testMissingTestIdCannotStartBulkUpdate(): void
    {
        $this->testClass->expects(self::never())->method('getInstances');
        $this->qtiTestService->expects(self::never())->method('getExistingQtiTestFile');

        $report = ($this->script)(['--test-id', '--published-only']);
        self::assertSame(Report::TYPE_ERROR, $report->getType());
        self::assertStringContainsString('The "--test-id" option requires a value', $report->getMessage());
    }

    private function configureDeliveryOrigins(): core_kernel_classes_Property
    {
        $originProperty = $this->createMock(core_kernel_classes_Property::class);
        $this->ontology->method('getProperty')->with(DeliveryAssemblyService::PROPERTY_ORIGIN)->willReturn(
            $originProperty
        );
        $this->deliveryClass->method('exists')->willReturn(true);
        return $originProperty;
    }

    private function createTest(string $uri): core_kernel_classes_Resource
    {
        $test = $this->createMock(core_kernel_classes_Resource::class);
        $test->method('getUri')->willReturn($uri);
        $test->method('exists')->willReturn(true);
        $test->method('isInstanceOf')->with($this->testClass)->willReturn(true);
        return $test;
    }
}
