<?php

/*
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation, under version 2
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
 * Copyright (c) 2026 (original work) Open Assessment Technologies SA
 */

declare(strict_types=1);

namespace oat\taoQtiTest\model\Infrastructure\Validation;

use Generator;
use oat\taoQtiTest\models\classes\runner\QtiRunnerInvalidResponsesException;
use qtism\common\datatypes\QtiDirectedPair;
use qtism\runtime\common\State;

class GraphicGapMatchResponseValidationStrategy implements InteractionResponseValidationStrategy
{
    private const QTI_CLASS = 'graphicGapMatchInteraction';

    public function isApplicable(array $itemData): bool
    {
        return $this->findInteractions($itemData['data']['body'] ?? [])->valid();
    }

    public function validate(array $itemData, State $responses): void
    {
        foreach ($this->findInteractions($itemData['data']['body'] ?? []) as $interaction) {
            $this->validateInteraction($interaction, $responses);
        }
    }

    private function findInteractions(array $element): Generator
    {
        if (($element['qtiClass'] ?? null) === self::QTI_CLASS) {
            yield $element;
            return;
        }

        foreach ($element as $child) {
            if (is_array($child)) {
                yield from $this->findInteractions($child);
            }
        }
    }

    private function validateInteraction(array $interaction, State $responses): void
    {
        $identifier = $interaction['attributes']['responseIdentifier'] ?? '';
        $value = $responses->getVariable($identifier)?->getValue();
        $pairs = $value instanceof QtiDirectedPair ? [$value] : $value;
        if (!is_iterable($pairs)) {
            return;
        }

        $imageLimits = $this->getMatchMaximums($interaction['gapImgs'] ?? []);
        $hotspotLimits = $this->getMatchMaximums($interaction['choices'] ?? []);
        $imageCounts = [];
        $hotspotCounts = [];

        foreach ($pairs as $pair) {
            if (!$pair instanceof QtiDirectedPair) {
                continue;
            }

            $image = $pair->getFirst();
            $hotspot = $pair->getSecond();
            // Older runners can emit the hotspot before the gap image.
            if (isset($hotspotLimits[$image], $imageLimits[$hotspot])) {
                [$image, $hotspot] = [$hotspot, $image];
            }
            if (!isset($imageLimits[$image])) {
                continue;
            }

            $imageCounts[$image] = ($imageCounts[$image] ?? 0) + 1;
            $hotspotCounts[$hotspot] = ($hotspotCounts[$hotspot] ?? 0) + 1;
            $hotspotMax = $hotspotLimits[$hotspot] ?? 0;
            if (
                ($imageLimits[$image] > 0 && $imageCounts[$image] > $imageLimits[$image])
                || ($hotspotMax > 0 && $hotspotCounts[$hotspot] > $hotspotMax)
            ) {
                throw new QtiRunnerInvalidResponsesException(
                    sprintf("Response '%s' exceeds a Graphic Gap Match association limit.", $identifier)
                );
            }
        }
    }

    private function getMatchMaximums(array $choices): array
    {
        $limits = [];
        foreach ($choices as $choice) {
            $limits[$choice['identifier']] = (int) ($choice['attributes']['matchMax'] ?? 0);
        }

        return $limits;
    }
}
