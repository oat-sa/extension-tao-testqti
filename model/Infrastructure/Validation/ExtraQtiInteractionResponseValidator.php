<?php

/*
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
 * Copyright (c) 2025 (original work) Open Assessment Technologies SA
 */

declare(strict_types=1);

namespace oat\taoQtiTest\model\Infrastructure\Validation;

use qtism\runtime\common\State;

class ExtraQtiInteractionResponseValidator
{
    /**
     * @var InteractionResponseValidationStrategy[]
     */
    private array $validationStrategies;

    /** @var InteractionResponseValidationStrategy[] */
    private array $constraintGatedStrategies = [];

    public function __construct(InteractionResponseValidationStrategy ...$validationStrategies)
    {
        $this->validationStrategies = $validationStrategies;
    }

    public function addConstraintGatedStrategy(InteractionResponseValidationStrategy $strategy): void
    {
        $this->constraintGatedStrategies[] = $strategy;
    }

    public function validate(array $itemData, State $responses, bool $constraintsChecked = false): void
    {
        $strategies = $constraintsChecked
            ? [...$this->constraintGatedStrategies, ...$this->validationStrategies]
            : $this->validationStrategies;

        foreach ($strategies as $validationStrategy) {
            if (!$validationStrategy->isApplicable($itemData)) {
                continue;
            }

            $validationStrategy->validate($itemData, $responses);
        }
    }
}
