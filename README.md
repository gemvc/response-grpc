# gemvc/response-grpc

gRPC HTTP/2 length-prefixed Protobuf response package for [GEMVC](https://gemvc.de), implementing [`gemvc/response-contracts`](https://github.com/gemvc/response-contracts).

- Encodes binary Protobuf messages into canonical 5-byte length-prefixed gRPC frames.
- Emits `grpc-status` and `grpc-message` HTTP/2 trailers via `$response->trailer()` on OpenSwoole.
- Self-documenting via `DocumentableResponseInterface` (`SYNTAX_PROTOBUF`, `isBinary: true`).

## Installation

```bash
composer require gemvc/response-grpc
```

## Usage

```php
use Gemvc\Response\Grpc\GrpcResponse;

public function getUser(): GrpcResponse
{
    return GrpcResponse::ok($protoReply->serializeToString());
}
```

## License

MIT
