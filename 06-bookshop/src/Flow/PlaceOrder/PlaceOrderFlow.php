<?php

declare(strict_types=1);

namespace App\Flow\PlaceOrder;

use App\Resource\Book\BookNotFoundException;
use App\Resource\Book\BookStore;
use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\ORM\Session;

/** Prices an order and keeps it: ten copies or more take 10% off. */
#[Singleton]
final readonly class PlaceOrderFlow
{
    public function __construct(
        private BookStore $books,
        private Session $session,
    ) {}

    public function handle(PlaceOrderInput $input): PlacedOrder
    {
        $book = $this->books->find($input->book) ?? throw BookNotFoundException::forId($input->book);
        $total = $book['price'] * $input->quantity;

        $order = new PlacedOrder(
            email: $input->email,
            book: $input->book,
            quantity: $input->quantity,
            total: $input->quantity >= 10 ? intdiv($total * 90, 100) : $total,
        );
        $this->session->persist($order);
        $this->session->flush();

        return $order;
    }
}
