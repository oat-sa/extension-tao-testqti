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
 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.
 *
 * Copyright (c) 2026 (original work) Open Assessment Technologies SA.
 */

declare(strict_types=1);

namespace oat\taoQtiTest\test\unit\models\classes;

use core_kernel_classes_Class as KernelClass;
use oat\generis\model\data\Ontology;
use oat\generis\test\ServiceManagerMockTrait;
use oat\generis\test\TestCase;
use oat\oatbox\reporting\Report;
use oat\oatbox\session\SessionService;
use oat\tao\model\accessControl\PermissionChecker;
use oat\tao\model\TaoOntology;
use PHPUnit\Framework\MockObject\MockObject;
use ReflectionMethod;
use taoItems_models_classes_ItemsService as ItemsService;
use taoQtiTest_models_classes_QtiTestService as QtiTestService;

class QtiTestServiceItemDestinationAccessTest extends TestCase
{
    use ServiceManagerMockTrait;

    private QtiTestService $sut;
    private SessionService|MockObject $sessionService;
    private PermissionChecker|MockObject $permissionChecker;

    protected function setUp(): void
    {
        $itemClass = $this->createMock(KernelClass::class);
        $itemClass->method('exists')->willReturn(true);

        $model = $this->createMock(Ontology::class);
        $model->method('getClass')->willReturn($itemClass);

        $itemsService = $this->createMock(ItemsService::class);
        $itemsService->method('isItemClass')->willReturn(true);

        $this->sessionService = $this->createMock(SessionService::class);
        $this->permissionChecker = $this->createMock(PermissionChecker::class);

        $this->sut = new QtiTestService();
        $this->sut->setModel($model);
        $this->sut->setServiceLocator(
            $this->getServiceManagerMock([
                SessionService::SERVICE_ID => $this->sessionService,
                PermissionChecker::class => $this->permissionChecker,
                ItemsService::class => $itemsService,
            ])
        );
    }

    public function testWithoutLoggedInUserSkipsPermissionCheck(): void
    {
        $this->sessionService->method('isAnonymous')->willReturn(true);
        $this->permissionChecker->expects($this->never())->method('hasWriteAccess');

        $report = new Report(Report::TYPE_INFO);

        $this->assertTrue($this->validate($report));
        $this->assertFalse($report->containsError());
    }

    public function testLoggedInUserWithWriteAccessIsAllowed(): void
    {
        $this->sessionService->method('isAnonymous')->willReturn(false);
        $this->permissionChecker
            ->expects($this->once())
            ->method('hasWriteAccess')
            ->with(TaoOntology::CLASS_URI_ITEM)
            ->willReturn(true);

        $report = new Report(Report::TYPE_INFO);

        $this->assertTrue($this->validate($report));
        $this->assertFalse($report->containsError());
    }

    public function testLoggedInUserWithoutWriteAccessIsRefused(): void
    {
        $this->sessionService->method('isAnonymous')->willReturn(false);
        $this->permissionChecker->method('hasWriteAccess')->willReturn(false);

        $report = new Report(Report::TYPE_INFO);

        $this->assertFalse($this->validate($report));
        $this->assertTrue($report->containsError());
    }

    private function validate(Report $report): bool
    {
        $method = new ReflectionMethod(QtiTestService::class, 'validateItemDestinationClassWriteAccess');

        return $method->invoke($this->sut, $report, null);
    }
}
