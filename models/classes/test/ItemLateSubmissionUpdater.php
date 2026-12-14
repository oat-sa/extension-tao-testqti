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

namespace oat\taoQtiTest\models\test;

use core_kernel_classes_Resource;
use DOMDocument;
use DOMElement;
use DOMXPath;
use oat\oatbox\reporting\Report;
use RuntimeException;
use taoQtiTest_models_classes_QtiTestService as QtiTestService;
use Throwable;

final class ItemLateSubmissionUpdater
{
    public function __construct(private QtiTestService $qtiTestService)
    {
    }

    public function update(core_kernel_classes_Resource $test, Report $report, bool $dryRun = false): int
    {
        $file = $this->qtiTestService->getExistingQtiTestFile($test);
        $source = $file->read();
        $document = new DOMDocument();
        if (
            $source === false || $source === ''
            || !$document->loadXML($source, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            || $document->documentElement->localName !== 'assessmentTest'
        ) {
            throw new RuntimeException('Unable to read the QTI test definition.');
        }

        $itemsToUpdate = $this->enableLateSubmission($document);
        if ($itemsToUpdate === []) {
            return 0;
        }

        if ($dryRun) {
            foreach ($itemsToUpdate as $item) {
                $report->add(Report::createInfo(sprintf('Would update item %s.', $item)));
            }
            return count($itemsToUpdate);
        }

        try {
            $updatedXml = $document->saveXML();
            if ($file->read() !== $source) {
                throw new RuntimeException('The test definition changed while it was being processed.');
            }
            if ($updatedXml === false || !$file->update($updatedXml)) {
                throw new RuntimeException('Unable to save the QTI test definition.');
            }
        } catch (Throwable $exception) {
            foreach ($itemsToUpdate as $item) {
                $report->add(Report::createError(sprintf(
                    'Could not update item %s. %s',
                    $item,
                    $exception->getMessage()
                )));
            }
            return 0;
        }

        foreach ($itemsToUpdate as $item) {
            $report->add(Report::createSuccess(sprintf('Updated item %s.', $item)));
        }

        return count($itemsToUpdate);
    }

    /** @return list<string> */
    private function enableLateSubmission(DOMDocument $document): array
    {
        $xpath = new DOMXPath($document);
        $prefix = '';
        $namespace = $document->documentElement->namespaceURI;
        if ($namespace !== null) {
            $xpath->registerNamespace('qti', $namespace);
            $prefix = 'qti:';
        }

        $timeLimits = $xpath->query(
            sprintf(
                '/%1$sassessmentTest/%1$stestPart/%1$sassessmentSection//%1$sassessmentItemRef/%1$stimeLimits',
                $prefix
            ),
            $document->documentElement,
            false
        );
        $updatedItems = [];

        /** @var DOMElement $limits */
        foreach ($timeLimits as $limits) {
            $minTime = $limits->getAttribute('minTime');
            $maxTime = $limits->getAttribute('maxTime');
            if (
                !(is_numeric($minTime) && (float) $minTime > 0)
                && !(is_numeric($maxTime) && (float) $maxTime > 0)
            ) {
                continue;
            }

            if (in_array(trim($limits->getAttribute('allowLateSubmission')), ['true', '1'], true)) {
                continue;
            }

            /** @var DOMElement $itemRef */
            $itemRef = $limits->parentNode;
            $limits->setAttribute('allowLateSubmission', 'true');
            $updatedItems[] = sprintf('%s (%s)', $itemRef->getAttribute('identifier'), $itemRef->getAttribute('href'));
        }

        return $updatedItems;
    }
}
