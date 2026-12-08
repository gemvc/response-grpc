<?php

declare(strict_types=1);

namespace Gemvc\Response\Grpc;

use Gemvc\Response\Contracts\DocumentableResponseInterface;
use Gemvc\Response\Contracts\ResponseDocSpec;
use Gemvc\Response\Contracts\ResponseInterface;

/**
 * gRPC HTTP/2 length-prefixed Protobuf response for GEMVC.
 *
 * Encodes binary payloads using the canonical 5-byte gRPC frame header
 * (`1-byte compressed flag` + `4-byte big-endian unsigned payload length`)
 * and emits `grpc-status` / `grpc-message` HTTP/2 trailers on OpenSwoole.
 */
class GrpcResponse implements ResponseInterface, DocumentableResponseInterface
{
    public const STATUS_OK = 0;
    public const STATUS_CANCELLED = 1;
    public const STATUS_UNKNOWN = 2;
    public const STATUS_INVALID_ARGUMENT = 3;
    public const STATUS_DEADLINE_EXCEEDED = 4;
    public const STATUS_NOT_FOUND = 5;
    public const STATUS_ALREADY_EXISTS = 6;
    public const STATUS_PERMISSION_DENIED = 7;
    public const STATUS_RESOURCE_EXHAUSTED = 8;
    public const STATUS_FAILED_PRECONDITION = 9;
    public const STATUS_ABORTED = 10;
    public const STATUS_OUT_OF_RANGE = 11;
    public const STATUS_UNIMPLEMENTED = 12;
    public const STATUS_INTERNAL = 13;
    public const STATUS_UNAVAILABLE = 14;
    public const STATUS_DATA_LOSS = 15;
    public const STATUS_UNAUTHENTICATED = 16;

    private string $frame;
    private int $grpcStatus;
    private string $grpcMessage;
    /** @var array<string, string|list<string>> */
    private array $headers;
    /** @var array<string, string> */
    private array $trailers;

    /**
     * @param string $binaryPayload Serialized Protobuf message bytes (e.g. `$message->serializeToString()`)
     * @param int $grpcStatus Canonical gRPC status code (`STATUS_*`)
     * @param string $grpcMessage Optional gRPC status message
     * @param bool $compressed Whether the payload is compressed (sets frame flag byte to 1)
     * @param array<string, string|list<string>> $headers Additional HTTP/2 headers
     * @param array<string, string> $trailers Additional HTTP/2 trailers
     */
    public function __construct(
        string $binaryPayload = '',
        int $grpcStatus = self::STATUS_OK,
        string $grpcMessage = '',
        bool $compressed = false,
        array $headers = [],
        array $trailers = [],
    ) {
        $this->grpcStatus = $grpcStatus;
        $this->grpcMessage = $grpcMessage;
        $this->frame = self::packFrame($binaryPayload, $compressed);

        $this->headers = array_merge([
            'Content-Type' => self::mediaType(),
        ], $headers);

        $baseTrailers = [
            'grpc-status' => (string) $grpcStatus,
        ];
        if ($grpcMessage !== '') {
            $baseTrailers['grpc-message'] = rawurlencode($grpcMessage);
        }
        $this->trailers = array_merge($baseTrailers, $trailers);
    }

    /**
     * Create a successful gRPC response (`grpc-status: 0`).
     */
    public static function ok(string $binaryPayload): self
    {
        return new self($binaryPayload, self::STATUS_OK);
    }

    /**
     * Create a gRPC error response with empty body and non-zero `grpc-status` trailer.
     */
    public static function error(int $grpcStatus, string $message = ''): self
    {
        return new self('', $grpcStatus, $message);
    }

    /**
     * Pack a binary Protobuf payload into a 5-byte length-prefixed gRPC frame.
     */
    public static function packFrame(string $binaryPayload, bool $compressed = false): string
    {
        if ($binaryPayload === '') {
            return '';
        }

        return pack('CN', $compressed ? 1 : 0, strlen($binaryPayload)) . $binaryPayload;
    }

    /**
     * Unpack a 5-byte length-prefixed gRPC frame into `[compressed, payload]`.
     *
     * @return array{compressed: bool, payload: string}
     */
    public static function unpackFrame(string $frame): array
    {
        if (strlen($frame) < 5) {
            return ['compressed' => false, 'payload' => ''];
        }

        $header = unpack('Ccompressed/Nlength', substr($frame, 0, 5));
        if (!is_array($header)) {
            return ['compressed' => false, 'payload' => ''];
        }

        $compressed = ((int) ($header['compressed'] ?? 0)) === 1;
        $length = (int) ($header['length'] ?? 0);

        return [
            'compressed' => $compressed,
            'payload' => substr($frame, 5, $length),
        ];
    }

    public function getFrame(): string
    {
        return $this->frame;
    }

    public function getGrpcStatus(): int
    {
        return $this->grpcStatus;
    }

    public function getGrpcMessage(): string
    {
        return $this->grpcMessage;
    }

    /**
     * @return array<string, string>
     */
    public function getTrailers(): array
    {
        return $this->trailers;
    }

    /**
     * gRPC always uses HTTP/2 status 200 and reports application status via `grpc-status` trailer.
     */
    public function getStatusCode(): int
    {
        return 200;
    }

    public function getContentType(): string
    {
        $ct = $this->headers['Content-Type'] ?? self::mediaType();
        return is_string($ct) ? $ct : self::mediaType();
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function show(): void
    {
        http_response_code(200);
        foreach ($this->headers as $name => $value) {
            if (is_array($value)) {
                foreach ($value as $single) {
                    header("{$name}: {$single}", false);
                }
            } else {
                header("{$name}: {$value}", true);
            }
        }
        // Classic SAPI fallback: emit grpc-status/grpc-message as headers when HTTP/2 trailers are unavailable
        foreach ($this->trailers as $name => $value) {
            header("{$name}: {$value}", true);
        }
        echo $this->frame;
    }

    public function showSwoole(object $response): void
    {
        foreach ($this->headers as $name => $value) {
            if (is_array($value)) {
                foreach ($value as $single) {
                    // @phpstan-ignore-next-line
                    $response->header($name, $single);
                }
            } else {
                // @phpstan-ignore-next-line
                $response->header($name, $value);
            }
        }
        // @phpstan-ignore-next-line
        $response->status(200);

        if (method_exists($response, 'trailer')) {
            foreach ($this->trailers as $name => $value) {
                $response->trailer($name, $value);
            }
        }

        // @phpstan-ignore-next-line
        $response->end($this->frame);
    }

    public static function mediaType(): string
    {
        return 'application/grpc+proto';
    }

    public static function documentExample(mixed $example, int $statusCode = 200): ResponseDocSpec
    {
        if (is_string($example) && $example !== '') {
            $body = $example;
        } elseif (is_array($example) && $example !== []) {
            $encoded = json_encode($example, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            $body = is_string($encoded) ? $encoded : '{}';
        } else {
            $body = "message Reply {\n  int64 id = 1;\n  string status = 2;\n}";
        }

        return new ResponseDocSpec(
            mediaType: self::mediaType(),
            syntaxHint: ResponseDocSpec::SYNTAX_PROTOBUF,
            exampleBody: $body,
            statusCode: 200,
            headers: ['grpc-status' => '0'],
            isStreaming: false,
            isBinary: true,
        );
    }
}
