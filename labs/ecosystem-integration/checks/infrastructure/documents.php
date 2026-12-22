<?php

declare(strict_types=1);

// MongoDB through kariricode/nosql.

use EcosystemLab\Check;
use KaririCode\NoSql\Contract\Document\DocumentClient;
use KaririCode\NoSql\Core\Document\MongoDocumentClient;
use KaririCode\NoSql\Core\Driver\Document\MongoDbConnection;
use KaririCode\NoSql\Exception\DuplicateKeyException;
use KaririCode\NoSql\ValueObject\DocumentConnectionParams;
use KaririCode\NoSql\ValueObject\IndexOptions;

$open = static fn(string $address): DocumentClient => new MongoDocumentClient(new MongoDbConnection(new DocumentConnectionParams(database: 'lab', hosts: [$address], replicaSet: 'lab')));

return [
    'MongoDB: documents, a unique index and a second client' => ['LAB_MONGO', static function (string $address) use ($open): string {
        $orders = 'orders_' . bin2hex(random_bytes(4));
        $client = $open($address);
        $client->createIndex($orders, ['number' => 1], new IndexOptions(unique: true));
        $client->insertOne($orders, ['number' => 1042, 'status' => 'open']);
        $client->updateOne($orders, ['number' => 1042], ['$set' => ['status' => 'paid']]);
        Check::same('paid', $open($address)->findOne($orders, ['number' => 1042])['status'] ?? null, 'What a second client reads');
        Check::refused(DuplicateKeyException::class, static fn() => $client->insertOne($orders, ['number' => 1042]), 'A repeated number');
        $client->dropCollection($orders);

        return 'DuplicateKeyException';
    }],
    'MongoDB: a transaction that throws leaves nothing' => ['LAB_MONGO', static function (string $address) use ($open): string {
        $orders = 'orders_' . bin2hex(random_bytes(4));
        $client = $open($address);
        $client->createCollection($orders);
        Check::refused(DomainException::class, static fn() => $client->transaction(static function (DocumentClient $transaction) use ($orders): never {
            $transaction->insertOne($orders, ['number' => 1]);

            throw new DomainException('rejected');
        }), 'The transaction');
        Check::same(0, $client->countDocuments($orders), 'Documents after the failure');
        $client->transaction(static fn(DocumentClient $transaction): mixed => $transaction->insertOne($orders, ['number' => 2]));
        Check::same(1, $client->countDocuments($orders), 'Documents after a commit');
        $client->dropCollection($orders);

        return 'replica set of one';
    }],
];
