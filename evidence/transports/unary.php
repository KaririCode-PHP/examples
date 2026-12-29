<?php

declare(strict_types=1);

use KaririCode\Grpc\Core\Codec\JsonCodec;
use KaririCode\Grpc\Contract\ServiceHandler;
use KaririCode\Grpc\Core\Handler\UnaryHandler;
use KaririCode\Grpc\Core\Message\{GrpcRequest, GrpcResponse, Metadata, Status};
use KaririCode\Grpc\Core\Server\{MethodDescriptor, ServiceRegistry};

require __DIR__ . '/quote.php';

final class Quotes implements ServiceHandler
{
    public function serviceName(): string { return 'orders.Quotes'; }

    public function handle(string $method, GrpcRequest $request): GrpcResponse
    {
        $codec = new JsonCodec();
        try {
            $input = $codec->decode($request->message);
        } catch (Throwable) {
            return GrpcResponse::error(Status::invalidArgument());
        }
        try {
            $price = quote($request->metadata->get('authorization', ''), $request->metadata->get('x-tenant', ''),
                $input, 'grpc');
            return GrpcResponse::ok($codec->encode($price));
        } catch (QuoteError $error) {
            return GrpcResponse::error(match ($error->getCode()) {
                401=>Status::unauthenticated(), 403=>Status::permissionDenied(), 404=>Status::notFound(),
                422=>Status::invalidArgument(), 429=>Status::resourceExhausted(), default=>Status::internal(),
            });
        }
    }
}

$envelope = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$registry = new ServiceRegistry();
$registry->register(new Quotes(), new MethodDescriptor('orders.Quotes', 'Quote'));
$request = new GrpcRequest('orders.Quotes', 'Quote', base64_decode($envelope['payload'], true),
    new Metadata($envelope['headers']), deadline: isset($envelope['deadline'])
        ? DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', $envelope['deadline'])) : null);
$response = (new UnaryHandler($registry))->handle($request);
echo json_encode(['status'=>$response->status->code->value, 'message'=>$response->message], JSON_THROW_ON_ERROR);
