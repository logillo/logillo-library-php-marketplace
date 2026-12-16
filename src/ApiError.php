<?php
namespace Logillo\Marketplace;

/**
 * A refused or failed Logillo API call: the API's error code and message, or
 * NETWORK when no answer came.
 */
final class ApiError extends \Exception {
	/** @var string */
	public $error_code;
	/** @var int */
	public $http_status;
	/** @var bool */
	public $retryable;
	/** @var string */
	public $request_id;
	/** @var array */
	public $details;
	/** @var bool */
	public $timed_out;

	public function __construct( $error_code, $message, $http_status = 0, $retryable = false, $request_id = '', array $details = array(), $timed_out = false ) {
		parent::__construct( $message );
		$this->error_code  = (string) $error_code;
		$this->http_status = (int) $http_status;
		$this->retryable   = (bool) $retryable;
		$this->request_id  = (string) $request_id;
		$this->details     = $details;
		$this->timed_out   = (bool) $timed_out;
	}

	/**
	 * The error a Logillo answer of status 400 or above carries, from its
	 * `error` envelope; an answer without one is named by its status.
	 *
	 * @param array $response The transport's answer: status and body.
	 */
	public static function from_response( array $response ) {
		$status  = (int) $response['status'];
		$decoded = json_decode( (string) $response['body'], true );
		$error   = is_array( $decoded ) && isset( $decoded['error'] ) && is_array( $decoded['error'] ) ? $decoded['error'] : array();
		return new self(
			isset( $error['code'] ) ? $error['code'] : 'HTTP_' . $status,
			isset( $error['message'] ) ? $error['message'] : sprintf( 'Logillo answered HTTP %d.', $status ),
			$status,
			! empty( $error['retryable'] ),
			isset( $error['requestId'] ) ? $error['requestId'] : '',
			isset( $error['details'] ) && is_array( $error['details'] ) ? $error['details'] : array()
		);
	}

	/**
	 * The carrier's own reasons for refusing, as the carrier gave them: the
	 * details under `carrier`, and under `documents` the document it needs.
	 *
	 * @return string[]
	 */
	public function carrier_reasons() {
		$reasons = array();
		foreach ( $this->details as $detail ) {
			if ( is_array( $detail ) && isset( $detail['field'] ) && in_array( $detail['field'], array( 'carrier', 'documents' ), true ) && ! empty( $detail['reason'] ) ) {
				$reasons[] = (string) $detail['reason'];
			}
		}
		return $reasons;
	}

	/**
	 * What Logillo support needs to find the call: the code, the request
	 * fields named other than the carrier's reasons, and the request id.
	 */
	public function support_reference() {
		$parts = array();
		foreach ( $this->details as $detail ) {
			if ( is_array( $detail ) && ! empty( $detail['field'] ) && ! in_array( $detail['field'], array( 'carrier', 'documents' ), true ) ) {
				$parts[] = $detail['field'] . ( empty( $detail['reason'] ) ? '' : ': ' . $detail['reason'] );
			}
		}
		$text = $this->error_code;
		if ( $parts ) {
			$text .= ' (' . implode( '; ', $parts ) . ')';
		}
		if ( '' !== $this->request_id ) {
			$text .= ', request ' . $this->request_id;
		}
		return trim( $text, ' ,' );
	}

	/**
	 * The message with the fields a validation failure names, for an order
	 * note or an admin notice.
	 */
	public function describe() {
		$text = $this->getMessage();
		$parts = array();
		foreach ( $this->details as $detail ) {
			if ( is_array( $detail ) && ! empty( $detail['field'] ) ) {
				$parts[] = $detail['field'] . ( empty( $detail['reason'] ) ? '' : ': ' . $detail['reason'] );
			}
		}
		if ( $parts ) {
			$text .= ' (' . implode( '; ', $parts ) . ')';
		}
		if ( '' !== $this->error_code ) {
			$text .= ' [' . $this->error_code . ']';
		}
		return $text;
	}
}
