<?php

namespace App\Clients\WordPress;

use App\Support\Utf8Text;
use RuntimeException;

/**
 * WordPress APIの取得に失敗したことを表す。
 *
 * 同期・反映で失敗した場合、応答本文の全文を記録するために保持する（D-10-03）。
 * 認証情報は含めない。
 * 応答本文は UTF-8 とは限らない（サーバーのエラーページなど）ため、記録できるよう UTF-8 に直して持つ（D-209-01）。
 */
class WordPressApiException extends RuntimeException
{
    public readonly ?string $body;

    public function __construct(
        string $message,
        public readonly string $method,
        public readonly string $url,
        public readonly ?int $status = null,
        ?string $body = null,
    ) {
        parent::__construct(Utf8Text::of($message));
        $this->body = Utf8Text::of($body);
    }
}
