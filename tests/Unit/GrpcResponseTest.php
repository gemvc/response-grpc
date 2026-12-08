<?php

declare(strict_types=1);

namespace Gemvc\Response\Grpc\Tests\Unit;

use Gemvc\Response\Contracts\DocumentableResponseInterface;
use Gemvc\Response\Contracts\ResponseDocSpec;
use Gemvc\Response\Contracts\ResponseInterface;
use Gemvc\Response\Grpc\GrpcResponse;
use PHPUnit\Framework\TestCase;

final class GrpcResponseTest extends TestCase
{
    public function testPacksAndUnpacksGrpcFrameAndEmitsSwooleTrailers(): void
    {
        $payload = "\x08\x2a\x12\x05Alice";
        $response = GrpcResponse::ok($payload);

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertInstanceOf(DocumentableResponseInterface::class, $response);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/grpc+proto', $response->getContentType());
        $this->assertSame(GrpcResponse::STATUS_OK, $response->getGrpcStatus());

        $unpacked = GrpcResponse::unpackFrame($response->getFrame());
        $this->assertFalse($unpacked['compressed']);
        $this->assertSame($payload, $unpacked['payload']);

        $capture = new class {
            public int $status = 0;
            public string $body = '';
            /** @var array<string, string> */
            public array $headers = [];
            /** @var array<string, string> */
            public array $trailers = [];
            public function header(string $k, string $v): void { $this->headers[$k] = $v; }
            public function status(int $c): void { $this->status = $c; }
            public function trailer(string $k, string $v): void { $this->trailers[$k] = $v; }
            public function end(string $b): void { $this->body = $b; }
        };

        $response->showSwoole($capture);
        $this->assertSame(200, $capture->status);
        $this->assertSame('application/grpc+proto', $capture->headers['Content-Type']);
        $this->assertSame('0', $capture->trailers['grpc-status']);
        $this->assertSame($response->getFrame(), $capture->body);
    }

    public function testErrorSetsGrpcStatusAndMessageTrailer(): void
    {
        $response = GrpcResponse::error(GrpcResponse::STATUS_NOT_FOUND, 'User not found');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(5, $response->getGrpcStatus());
        $this->assertSame('', $response->getFrame());
        $this->assertSame('5', $response->getTrailers()['grpc-status']);
        $this->assertSame('User%20not%20found', $response->getTrailers()['grpc-message']);
    }

    public function testDocumentExampleReturnsProtobufSpec(): void
    {
        $spec = GrpcResponse::documentExample([]);

        $this->assertSame('application/grpc+proto', $spec->mediaType);
        $this->assertSame(ResponseDocSpec::SYNTAX_PROTOBUF, $spec->syntaxHint);
        $this->assertTrue($spec->isBinary);
        $this->assertSame('0', $spec->headers['grpc-status']);
    }
}
