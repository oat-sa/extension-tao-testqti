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
 * Copyright (c) 2026 (original work) Open Assessment Technologies SA.
 */

declare(strict_types=1);

namespace oat\taoQtiTest\scripts\cli;

use core_kernel_classes_Resource;
use oat\generis\model\data\Ontology;
use oat\oatbox\extension\AbstractAction;
use oat\oatbox\reporting\Report;
use oat\tao\model\TaoOntology;
use oat\taoDeliveryRdf\model\DeliveryAssemblyService;
use oat\taoQtiTest\models\test\ItemLateSubmissionUpdater;
use RuntimeException;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
use tao_helpers_Uri;
use taoQtiTest_models_classes_QtiTestService as QtiTestService;
use Throwable;

final class EnableItemLateSubmission extends AbstractAction
{
    public function __invoke($params): Report
    {
        try {
            $input = new ArgvInput(array_merge([self::class], $params), new InputDefinition([
                new InputOption('test-id', null, InputOption::VALUE_REQUIRED),
                new InputOption('published-only', null, InputOption::VALUE_NONE),
                new InputOption('dry-run', null, InputOption::VALUE_NONE),
                new InputOption('help', 'h', InputOption::VALUE_NONE),
            ]));

            if ($input->getOption('help')) {
                return Report::createInfo(
                    "Enable late submission for item-level timers in QTI tests.\n"
                    . "Usage: php index.php '" . self::class . "' [--test-id ID] [--published-only] [--dry-run]\n"
                    . "  --test-id ID       Process one test by its TAO resource URI or local ID.\n"
                    . "  --published-only   Process only tests linked to an existing delivery.\n"
                    . "  --dry-run          Preview which item references would be updated."
                );
            }

            $dryRun = $input->getOption('dry-run');
            $container = $this->getServiceManager()->getContainer();
            $tests = $this->findTests(
                $container->get(Ontology::SERVICE_ID),
                $input->getOption('test-id'),
                $input->getOption('published-only')
            );
            if ($tests === []) {
                return Report::createInfo(
                    ($dryRun ? 'Dry run. ' : '') . 'No tests matched the requested scope.'
                );
            }
            $updater = new ItemLateSubmissionUpdater($container->get(QtiTestService::class));
        } catch (Throwable $exception) {
            return Report::createError($exception->getMessage());
        }

        $report = Report::createInfo('');
        $totalTests = count($tests);
        $processed = 0;
        $failedTests = 0;
        $affectedTests = 0;
        $affectedItems = 0;

        foreach ($tests as $test) {
            $testUri = $test->getUri();
            printf(
                "%s[%d/%d] Processing test %s\n",
                $dryRun ? '[Dry run] ' : '',
                ++$processed,
                $totalTests,
                $testUri
            );
            $testReport = Report::createInfo(sprintf('Test %s', $testUri));

            try {
                $affectedCount = $updater->update($test, $testReport, $dryRun);
                $affectedItems += $affectedCount;
                $affectedTests += (int) ($affectedCount > 0);
            } catch (Throwable $exception) {
                $testReport->add(Report::createError(sprintf(
                    'Could not inspect the items. %s',
                    $exception->getMessage()
                )));
            }

            if ($testReport->contains(Report::TYPE_ERROR)) {
                ++$failedTests;
            }
            if ($testReport->hasChildren()) {
                $report->add($testReport);
            }
        }

        if ($failedTests > 0) {
            $report->setType(Report::TYPE_ERROR);
        }
        $report->setMessage(sprintf(
            $dryRun
                ? 'Dry run. Scanned %d test(s). Would update %d item reference(s) in %d test(s). %d test(s) had errors.'
                : 'Processed %d test(s). Updated %d item reference(s) in %d test(s). %d test(s) had errors.',
            $totalTests,
            $affectedItems,
            $affectedTests,
            $failedTests
        ));

        return $report;
    }

    /** @return array<string, core_kernel_classes_Resource> */
    private function findTests(Ontology $ontology, ?string $testId, bool $publishedOnly): array
    {
        $testClass = $ontology->getClass(TaoOntology::CLASS_URI_TEST);
        $testUri = $testId === null ? null : $this->normalizeTestId($testId);
        if ($testUri === null) {
            $tests = $testClass->getInstances(true);
        } else {
            $test = $ontology->getResource($testUri);
            if (!$test->exists() || !$test->isInstanceOf($testClass)) {
                throw new RuntimeException(sprintf('Test %s was not found.', $testUri));
            }

            $tests = [$testUri => $test];
        }

        if (!$publishedOnly || $tests === []) {
            return $tests;
        }

        $deliveryClass = $ontology->getClass(TaoOntology::CLASS_URI_ASSEMBLED_DELIVERY);
        if (!$deliveryClass->exists()) {
            throw new RuntimeException('The TAO delivery class is required to identify published tests.');
        }

        $publishedTests = [];
        $originProperty = DeliveryAssemblyService::PROPERTY_ORIGIN;
        $origins = $deliveryClass->getInstancesPropertyValues(
            $ontology->getProperty($originProperty),
            $testUri === null ? [] : [$originProperty => $testUri],
            ['recursive' => true, 'like' => false, 'distinct' => true]
        );
        foreach ($origins as $origin) {
            if ($origin instanceof core_kernel_classes_Resource) {
                $publishedTests[$origin->getUri()] = true;
            }
        }

        return array_intersect_key($tests, $publishedTests);
    }

    private function normalizeTestId(string $testId): string
    {
        $testId = trim($testId);
        if (tao_helpers_Uri::isUriEncoded($testId)) {
            $testId = tao_helpers_Uri::decode($testId);
        }
        if (preg_match('/^#?[A-Za-z0-9_-]+$/D', $testId) === 1) {
            return rtrim(LOCAL_NAMESPACE, '#') . '#' . ltrim($testId, '#');
        }
        if (filter_var($testId, FILTER_VALIDATE_URL) === false) {
            throw new RuntimeException('Provide a valid TAO resource URI or local ID for --test-id.');
        }

        return $testId;
    }
}
