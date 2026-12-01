<?php

namespace App\Tests\Unit\Entity;

use App\Domain\Order\OrderStatus;
use App\Domain\Quantity\Unit;
use App\Domain\Security\StaffRole;
use App\Entity\Dish;
use App\Entity\OrderLine;
use App\Entity\Recipe;
use App\Entity\RestaurantOrder;
use App\Entity\User;
use DomainException;
use PHPUnit\Framework\TestCase;

final class RestaurantOrderTest extends TestCase
{
    public function testOnlyServerOrManagerCanCreateOrder(): void
    {
        $kitchenUser = new User('kitchen@example.com', 'hashed-password', [StaffRole::KITCHEN]);

        $this->expectException(\InvalidArgumentException::class);
        new RestaurantOrder($kitchenUser);
    }

    public function testCannotPlaceEmptyOrder(): void
    {
        $order = new RestaurantOrder($this->server());

        $this->expectException(DomainException::class);
        $order->place();
    }

    public function testCannotAddLineAfterOrderIsPlaced(): void
    {
        $order = new RestaurantOrder($this->server());
        $line = OrderLine::forDish($this->dish());
        $order->addLine($line);
        $order->place();

        $this->expectException(DomainException::class);
        $order->addLine(OrderLine::forDish($this->dish()));
    }

    public function testOrderCompletesAfterAllLinesAreServed(): void
    {
        $order = new RestaurantOrder($this->server(), 5);
        $line = OrderLine::forDish($this->dish());
        $order->addLine($line);
        $order->place();
        $line->startPreparation();
        $line->markReady();
        $line->markServed(250);
        $order->markServed();

        self::assertSame(OrderStatus::SERVED, $order->getStatus());
    }

    public function testCancellationMarksUnservedLinesCancelled(): void
    {
        $order = new RestaurantOrder($this->server());
        $line = OrderLine::forDish($this->dish());
        $order->addLine($line);
        $order->place();
        $order->cancel();

        self::assertSame(OrderStatus::CANCELLED, $order->getStatus());
        self::assertSame(\App\Domain\Order\OrderLineStatus::CANCELLED, $line->getStatus());
    }

    private function server(): User
    {
        return new User('server@example.com', 'hashed-password', [StaffRole::SERVER]);
    }

    private function dish(): Dish
    {
        return new Dish('Soup', new Recipe('Soup recipe', 1_000, Unit::PIECE), 900);
    }
}
