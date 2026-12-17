<?php
/**
 * Unit tests for the library. Run: php tests/run.php (make test).
 */

require dirname( __DIR__ ) . '/vendor/autoload.php';

use Logillo\Marketplace\ApiClient;
use Logillo\Marketplace\ApiError;
use Logillo\Marketplace\BookingRequest;
use Logillo\Marketplace\ContractCheck;
use Logillo\Marketplace\Parcels;
use Logillo\Marketplace\PointLimits;
use Logillo\Marketplace\PriceRequest;
use Logillo\Marketplace\PriceSearch;
use Logillo\Marketplace\Quote;
use Logillo\Marketplace\RateBook;
use Logillo\Marketplace\Regions;
use Logillo\Marketplace\Schedule;
use Logillo\Marketplace\SettingsRules;
use Logillo\Marketplace\Statuses;
use Logillo\Marketplace\Store;
use Logillo\Marketplace\SyncPlan;
use Logillo\Marketplace\TerminalCheck;
use Logillo\Marketplace\TerminalLists;
use Logillo\Marketplace\Transport;
use Logillo\Marketplace\Units;
use Logillo\Marketplace\Updates;

$failures = 0;
$checks   = 0;

function check( $name, $got, $want ) {
	global $failures, $checks;
	$checks++;
	$same = is_float( $want ) || is_float( $got ) ? abs( (float) $got - (float) $want ) < 0.0001 : $got === $want;
	if ( ! $same ) {
		$failures++;
		fwrite( STDERR, "FAIL {$name}\n  got:  " . var_export( $got, true ) . "\n  want: " . var_export( $want, true ) . "\n" );
	}
}

// Units.
check( 'grams to kilograms', Units::to_kg( 500, 'g' ), 0.5 );
check( 'pounds to kilograms', Units::to_kg( 2, 'lbs' ), 0.90718474 );
check( 'kilograms stay', Units::to_kg( 1.25, 'kg' ), 1.25 );
check( 'metres to centimetres', Units::to_cm( 1.2, 'm' ), 120.0 );
check( 'inches to centimetres', Units::to_cm( 10, 'in' ), 25.4 );
check( 'millimetres to centimetres', Units::to_cm( 155, 'mm' ), 15.5 );

// Parcels.
$rules = array(
	'default_weight'    => 0.5,
	'packaging_weight'  => 0.2,
	'box'               => array( 30, 20, 15 ),
	'max_parcel_weight' => 25,
);
check(
	'the box grows to fit the largest item, goods plus packaging',
	Parcels::pack( array( array( 'quantity' => 2, 'weightKg' => 1.5, 'lengthCm' => 10, 'widthCm' => 40, 'heightCm' => 30 ) ), $rules ),
	array( array( 'code' => 'PACK', 'lengthCm' => 40, 'widthCm' => 30, 'heightCm' => 15, 'weightKg' => 3.2, 'quantity' => 1 ) )
);
check(
	'a product without a weight weighs the default, without sizes takes the box',
	Parcels::pack( array( array( 'quantity' => 3 ) ), $rules ),
	array( array( 'code' => 'PACK', 'lengthCm' => 30, 'widthCm' => 20, 'heightCm' => 15, 'weightKg' => 1.7, 'quantity' => 1 ) )
);
check(
	'goods heavier than the limit split evenly over more boxes',
	Parcels::pack( array( array( 'quantity' => 4, 'weightKg' => 15 ) ), $rules ),
	array( array( 'code' => 'PACK', 'lengthCm' => 30, 'widthCm' => 20, 'heightCm' => 15, 'weightKg' => 20.2, 'quantity' => 3 ) )
);
check( 'nothing to ship is no parcel', Parcels::pack( array( array( 'quantity' => 0, 'weightKg' => 1 ) ), $rules ), array() );
check(
	'sizes are rounded up to whole centimetres',
	Parcels::pack( array( array( 'quantity' => 1, 'weightKg' => 0.3, 'lengthCm' => 35.2, 'widthCm' => 5, 'heightCm' => 5 ) ), $rules )[0]['lengthCm'],
	36
);

// Schedule (2026-11-17 is a Tuesday).
$tallinn = new DateTimeZone( 'Europe/Tallinn' );
$at      = static function ( $moment ) use ( $tallinn ) {
	return new DateTimeImmutable( $moment, $tallinn );
};
check( 'before the cut-off: today', Schedule::collection_date( $at( '2026-11-17 10:00' ), '14:00', 0 )->format( 'Y-m-d' ), '2026-11-17' );
check( 'at the cut-off: the next working day', Schedule::collection_date( $at( '2026-11-17 14:00' ), '14:00', 0 )->format( 'Y-m-d' ), '2026-11-18' );
check( 'Friday after the cut-off: Monday', Schedule::collection_date( $at( '2026-11-20 15:00' ), '14:00', 0 )->format( 'Y-m-d' ), '2026-11-23' );
check( 'Saturday: Monday', Schedule::collection_date( $at( '2026-11-21 09:00' ), '14:00', 0 )->format( 'Y-m-d' ), '2026-11-23' );
check( 'a day to prepare: the next working day', Schedule::collection_date( $at( '2026-11-17 10:00' ), '14:00', 1 )->format( 'Y-m-d' ), '2026-11-18' );
check( 'two days to prepare from Thursday: Monday', Schedule::collection_date( $at( '2026-11-19 10:00' ), '14:00', 2 )->format( 'Y-m-d' ), '2026-11-23' );
list( $ready, $close ) = Schedule::window( $at( '2026-11-18 00:00' ), '09:00', '17:00' );
check( 'the window opens at the ready time', $ready->format( DATE_RFC3339 ), '2026-11-18T09:00:00+02:00' );
check( 'the window closes at the collect-by time', $close->format( DATE_RFC3339 ), '2026-11-18T17:00:00+02:00' );
list( , $short ) = Schedule::window( $at( '2026-11-18 00:00' ), '16:30', '16:00' );
check( 'a window closing before it opens lasts an hour', $short->format( 'H:i' ), '17:30' );

// Rate book.
$quotes = array(
	array( 'id' => 'eco-a', 'sellPrice' => 700, 'currency' => 'EUR', 'serviceTier' => array( 'code' => 'economy' ) ),
	array( 'id' => 'std', 'sellPrice' => 900, 'currency' => 'EUR', 'serviceTier' => array( 'code' => 'standard' ), 'carrierServiceId' => 'svc-std' ),
	array( 'id' => 'eco-b', 'sellPrice' => 500, 'currency' => 'EUR', 'serviceTier' => array( 'code' => 'economy' ), 'carrierServiceId' => 'svc-eco' ),
	array( 'id' => 'exp', 'sellPrice' => 1500, 'currency' => 'EUR', 'serviceTier' => array( 'code' => 'express' ) ),
	array( 'id' => 'none', 'sellPrice' => 800, 'currency' => 'EUR' ),
	array( 'id' => 'pln', 'sellPrice' => 100, 'currency' => 'PLN', 'serviceTier' => array( 'code' => 'economy' ) ),
	array( 'id' => 'unpriced', 'currency' => 'EUR' ),
);
$ids = static function ( array $chosen ) {
	return array_map(
		static function ( $quote ) {
			return $quote['id'];
		},
		$chosen
	);
};
check( 'tiers: the cheapest of each, cheapest first, in the shop currency', $ids( RateBook::select( $quotes, 'tiers', 'EUR' ) ), array( 'eco-b', 'none', 'std', 'exp' ) );
check( 'cheapest: one', $ids( RateBook::select( $quotes, 'cheapest', 'eur' ) ), array( 'eco-b' ) );
check( 'all: every priced quote in the shop currency', $ids( RateBook::select( $quotes, 'all', 'EUR' ) ), array( 'eco-b', 'eco-a', 'none', 'std', 'exp' ) );
check( 'no quote in the shop currency: none', RateBook::select( $quotes, 'tiers', 'SEK' ), array() );
check( 'markup percent and fixed', RateBook::shopper_cost( 789, 10, 0.5, 0 ), 9.18 );
check( 'rounded up to 0.50', RateBook::shopper_cost( 789, 10, 0.5, 0.5 ), 9.5 );
check( 'rounded up to whole', RateBook::shopper_cost( 789, 0, 0, 1 ), 8.0 );
check( 'a whole amount stays', RateBook::shopper_cost( 800, 0, 0, 1 ), 8.0 );
check( 'replacement: the same service', RateBook::replacement( $quotes, 'svc-std', 'economy', 'EUR' )['id'], 'std' );
check( 'replacement: else the cheapest of the same tier', RateBook::replacement( $quotes, 'svc-gone', 'express', 'EUR' )['id'], 'exp' );
check( 'replacement: else the cheapest', RateBook::replacement( $quotes, '', '', 'EUR' )['id'], 'eco-b' );
check( 'replacement: another currency when the shop currency has none', RateBook::replacement( $quotes, '', '', 'SEK' )['id'], 'pln' );
check( 'replacement: nothing priced', RateBook::replacement( array(), '', '', 'EUR' ), null );

// Parcel terminal limits.
$locker = array( 'maxPackages' => 1, 'maxWeightKg' => 30, 'maxLengthCm' => 36, 'maxWidthCm' => 60, 'maxHeightCm' => 64 );
$box    = static function ( $quantity, $kg, $l, $w, $h ) {
	return array( array( 'quantity' => $quantity, 'weightKg' => $kg, 'lengthCm' => $l, 'widthCm' => $w, 'heightCm' => $h ) );
};
check( 'a box within the compartment fits', PointLimits::fits( $locker, $box( 1, 5, 30, 20, 15 ) ), true );
check( 'the stated sides are a compartment whichever is length', PointLimits::fits( $locker, $box( 1, 5, 62, 58, 30 ) ), true );
check( 'a side over its rank does not fit', PointLimits::fits( $locker, $box( 1, 5, 70, 20, 15 ) ), false );
check( 'too heavy does not fit', PointLimits::fits( $locker, $box( 1, 31, 30, 20, 15 ) ), false );
check( 'too many packages do not fit', PointLimits::fits( $locker, $box( 2, 5, 30, 20, 15 ) ), false );
check( 'a terminal stating no limits takes anything', PointLimits::fits( array(), $box( 5, 80, 200, 100, 100 ) ), true );
check( 'two stated sides are read as length and width', PointLimits::fits( array( 'maxLengthCm' => 40, 'maxWidthCm' => 30 ), $box( 1, 1, 35, 31, 10 ) ), false );

// What a parcel terminal option keeps of the contract checks, per country.
$now       = 1800000000;
$available = array( 'status' => 'available', 'at' => $now - 100, 'tried' => $now - 100, 'failed' => false );
check( 'delivers only on an answer that it does', array( ContractCheck::offered( $available ), ContractCheck::offered( array( 'status' => 'unavailable' ) ), ContractCheck::offered( null ) ), array( true, false, false ) );
$failed = ContractCheck::after( $available, array( 'status' => 'unavailable', 'error' => true ), $now );
check( 'a try that cannot reach Logillo keeps the last answer', array( $failed['status'], $failed['at'], $failed['failed'] ), array( 'available', $now - 100, true ) );
check( 'an answer replaces the record', ContractCheck::after( $available, array( 'status' => 'unavailable' ), $now ), array( 'status' => 'unavailable', 'at' => $now, 'tried' => $now, 'failed' => false ) );
check(
	'a 0.2.0 check becomes its country\'s record',
	ContractCheck::records( array( 'status' => 'available', 'country' => 'ee', 'at' => 5 ) ),
	array( 'EE' => array( 'status' => 'available', 'at' => 5, 'tried' => 5, 'failed' => false ) )
);
check( 'nothing saved: no records', ContractCheck::records( null ), array() );

// The plan of a network sync.
$zones    = array(
	array( 'id' => 1, 'name' => 'Baltics', 'countries' => array( 'EE', 'LV' ), 'keys' => array( 'lockers-b' ), 'courier' => false ),
	array( 'id' => 2, 'name' => 'Finland', 'countries' => array( 'FI' ), 'keys' => array(), 'courier' => true ),
	array( 'id' => 3, 'name' => 'Rest', 'countries' => array(), 'keys' => array(), 'courier' => false ),
);
$networks = array(
	'EE' => array( 'lockers-a' => 'Lockers A', 'lockers-b' => 'Lockers B' ),
	'LV' => array( 'lockers-a' => 'Lockers A' ),
	'FI' => array(),
);
$tasks = SyncPlan::tasks( $zones, $networks );
check(
	'per zone naming countries: its courier, then each network with the zone countries it has terminals in',
	array_map(
		static function ( $t ) {
			return $t['kind'] . ' ' . $t['zone'] . ' ' . $t['key'] . ' ' . implode( '+', $t['countries'] ) . ' ' . var_export( $t['outcome'], true );
		},
		$tasks
	),
	array( "courier Baltics  EE+LV 'deliver'", 'terminal Baltics lockers-a EE+LV NULL', "terminal Baltics lockers-b EE 'exists'", "courier Finland  FI 'exists'" )
);
check( 'a zone without a courier option gets one first, unchecked', SyncPlan::next( $tasks ), 0 );
$tasks[0]['outcome'] = 'created';
check( 'then the networks; one the zone has an option for is not checked', SyncPlan::next( $tasks ), 1 );
$tasks = array_values( array_slice( $tasks, 1 ) );
$task  = SyncPlan::advance( $tasks[0], SyncPlan::UNAVAILABLE );
check( 'a country without delivery checks the next', array( $task['outcome'], $task['next'] ), array( null, 1 ) );
check( 'the first country that delivers ends it: an option is made', SyncPlan::advance( $task, SyncPlan::AVAILABLE )['outcome'], 'deliver' );
check( 'no country delivers: not delivered', SyncPlan::advance( $task, SyncPlan::UNAVAILABLE )['outcome'], SyncPlan::UNAVAILABLE );
check( 'no answer and no delivery: no answer, to sync again', SyncPlan::advance( SyncPlan::advance( $tasks[0], SyncPlan::NO_ANSWER ), SyncPlan::UNAVAILABLE )['outcome'], SyncPlan::NO_ANSWER );
$tasks[0]['outcome'] = 'created';
check( 'every task ended: nothing next, all done', array( SyncPlan::next( $tasks ), SyncPlan::progress( $tasks ) ), array( null, array( 3, 3 ) ) );

// Units of both platforms.
check( 'PrestaShop writes pounds as lb', Units::to_kg( 1, 'lb' ), 0.45359237 );

// Regions.
check( 'development is listed only when asked for', array( array_keys( Regions::all() ), array_keys( Regions::all( true ) ) ), array( array( 'eu-north' ), array( 'eu-north', 'dev' ) ) );
check( 'an unlisted region reads as the default', Regions::key( 'dev' ), 'eu-north' );
check( 'a test site override wins', Regions::api_base( 'eu-north', false, 'http://mock/api/v1' ), 'http://mock/api/v1' );

// Price inquiries.
$settings = array(
	'party_id'            => 'party-1',
	'pickup_country'      => 'EE',
	'pickup_postcode'     => '10111',
	'pickup_city'         => 'Tallinn',
	'pickup_street1'      => 'Example street 1',
	'pickup_street2'      => '',
	'pickup_company'      => 'Example Shop',
	'pickup_contact_name' => 'Example Person',
	'pickup_phone'        => '+3720000000',
	'pickup_email'        => 'shop@example.com',
	'default_weight'      => 0.5,
	'packaging_weight'    => 0.2,
	'box_length'          => 30,
	'box_width'           => 20,
	'box_height'          => 15,
	'max_parcel_weight'   => 25,
	'register_pickup'     => 'yes',
	'pickup_from'         => '09:00',
	'pickup_to'           => '17:00',
);
$day      = new DateTimeImmutable( '2026-11-18', new DateTimeZone( 'Europe/Tallinn' ) );
$to       = array( 'country' => 'ee', 'postcode' => '50101', 'city' => 'Tartu', 'address_1' => 'Example street 2', 'company' => '' );
$request  = PriceRequest::build( $to, array( array( 'quantity' => 1, 'weightKg' => 1 ) ), $settings, $day );
check( 'an inquiry to an address: its country upper-case, a household, blanks left out', array( $request['deliveryCountryCode'], $request['deliveryResidential'], isset( $request['pickupStreetLine2'] ), $request['pickupDate'] ), array( 'EE', true, false, '2026-11-18' ) );
check( 'no postcode: no inquiry', PriceRequest::build( array( 'country' => 'EE' ), array( array( 'quantity' => 1 ) ), $settings, $day ), null );
check( 'no company connected: no inquiry', PriceRequest::build( $to, array( array( 'quantity' => 1 ) ), array( 'party_id' => '' ) + $settings, $day ), null );
$to_place = PriceRequest::default_parcel( $settings, $day, 'place-1' );
check( 'to a place of terminals: the place, no address, no household', array( $to_place['deliveryPickupPointPlaceId'], isset( $to_place['deliveryCountryCode'] ), $to_place['deliveryResidential'], $to_place['packages'][0]['weightKg'] ), array( 'place-1', false, false, 0.7 ) );

// Booking requests.
$order = array( 'reference' => '1001', 'idempotency_key' => 'key-1', 'company' => 'Example Ltd', 'person' => 'Example Person', 'phone' => '+3720000001', 'email' => 'customer@example.com', 'terminal' => false );
$body  = BookingRequest::build( array( 'id' => 'q1', 'pickup_date' => '2026-11-18', 'pickup_mode' => 'on_demand' ), $order, $settings, new DateTimeZone( 'Europe/Tallinn' ) );
check( 'a company is the recipient; a courier is ordered in the window', array( $body['recipientName'], $body['registerPickup'], $body['pickupReadyAt'], $body['pickupCloseAt'] ), array( 'Example Ltd', true, '2026-11-18T09:00:00+02:00', '2026-11-18T17:00:00+02:00' ) );
$body = BookingRequest::build( array( 'id' => 'q1', 'pickup_date' => '2026-11-18', 'pickup_mode' => 'drop_off' ), array( 'terminal' => true ) + $order, $settings, new DateTimeZone( 'Europe/Tallinn' ) );
check( 'to a terminal the person is the recipient; a drop-off needs no window', array( $body['recipientName'], isset( $body['pickupReadyAt'] ) ), array( 'Example Person', false ) );
$body = BookingRequest::build( array( 'id' => 'q1', 'pickup_date' => '2026-11-18', 'pickup_mode' => 'on_demand' ), $order, array( 'register_pickup' => 'no' ) + $settings, new DateTimeZone( 'Europe/Tallinn' ) );
check( 'without courier ordering an on-demand service gets no window', isset( $body['pickupReadyAt'] ), false );
check( 'a booking outcome', BookingRequest::outcome( array( 'success' => array( 'shipmentBookingId' => 'b1', 'bookingNumber' => 'BKG-1', 'labelAvailable' => true ) ) )['booking_number'], 'BKG-1' );
check( 'an answer without a booking', BookingRequest::outcome( array( 'failure' => array() ) ), null );

// Quotes kept with an order.
$chosen = Quote::chosen( array( 'id' => 'q1', 'sellPrice' => 649, 'currency' => 'EUR', 'validUntil' => gmdate( 'c', 2000 ), 'serviceTier' => array( 'code' => 'economy' ) ), 'p1', '2026-11-18' );
check( 'a chosen quote keeps what booking needs', array( $chosen['quote_id'], $chosen['tier'], $chosen['sell_price'] ), array( 'q1', 'economy', 649 ) );
check( 'bookable while it holds ten minutes more', array( Quote::still_bookable( $chosen, '2026-11-18', 1000 ), Quote::still_bookable( $chosen, '2026-11-18', 1500 ), Quote::still_bookable( $chosen, '2026-11-19', 1000 ) ), array( true, false, false ) );
check( 'the estimate: a date first', Quote::estimate( array( 'deliveryEstimateTo' => '2026-12-08T18:00:00Z', 'transitTimeMax' => 2, 'transitTimeUnit' => 'hours' ) ), array( 'by' => '2026-12-08' ) );
check( 'else the transit span', Quote::estimate( array( 'transitTimeMin' => 1, 'transitTimeMax' => 3, 'transitTimeUnit' => 'business_days' ) ), array( 'min' => 1, 'max' => 3, 'unit' => 'business_days' ) );
check( 'no estimate', Quote::estimate( array() ), null );
check( 'a name: the service, else the carrier', array( Quote::name( array( 'carrierServiceName' => ' ', 'carrierName' => 'Example' ) ), Quote::name( array() ) ), array( 'Example', '' ) );

// Statuses and updates.
check( 'final statuses', array( Statuses::is_final( 'delivered' ), Statuses::is_final( 'in_transit' ) ), array( true, false ) );
check( 'a status answer', Statuses::read( array( 'status' => 'in_transit', 'trackingUrl' => 'https://t.example/1' ) )['tracking_url'], 'https://t.example/1' );
$update = array( 'version' => '1.2.0', 'package' => 'https://example.com/a.zip', 'changelog' => array( '1.2.0' => array( 'a <b> & "c"' ) ) );
check( 'a newer version is offered, the same or older not', array( Updates::newer( $update, '1.1.9' ), Updates::newer( $update, '1.2.0' ), Updates::newer( $update, '1.10.0' ) ), array( true, false, false ) );
check( 'an update file without a package or with a version not x.y.z offers nothing', array( Updates::valid( array( 'version' => '1.0.0' ) ), Updates::valid( array( 'version' => 'latest', 'package' => 'https://example.com/a.zip' ) ), Updates::valid( null ) ), array( null, null, null ) );
check( 'changelog lines are escaped', Updates::changelog_html( $update ), '<h4>1.2.0</h4><ul><li>a &lt;b&gt; &amp; &quot;c&quot;</li></ul>' );

// Stores and transports stand-ins for the classes that call out.
final class MemoryStore implements Store {
	public $values = array();
	public function get( $key ) {
		return isset( $this->values[ $key ] ) ? $this->values[ $key ] : null;
	}
	public function set( $key, $value, $ttl ) {
		$this->values[ $key ] = $value;
	}
	public function delete( $key ) {
		unset( $this->values[ $key ] );
	}
}
final class ScriptedTransport implements Transport {
	public $answers = array();
	public $asked   = array();
	public function request( $method, $url, array $headers, $body, $timeout ) {
		$this->asked[] = $method . ' ' . $url;
		foreach ( $this->answers as $pattern => $answer ) {
			if ( preg_match( $pattern, $method . ' ' . $url ) ) {
				if ( $answer instanceof ApiError ) {
					throw $answer;
				}
				return array( 'status' => $answer[0], 'headers' => array(), 'body' => json_encode( $answer[1] ) );
			}
		}
		return array( 'status' => 404, 'headers' => array(), 'body' => '{}' );
	}
}

// Terminal lists.
$http         = new ScriptedTransport();
$http->answers = array(
	'#index\.json$#'  => array( 200, array( 'countries' => array( 'EE' => array( array( 'key' => 'lockers', 'network' => 'Lockers', 'points' => 2, 'file' => 'EE/lockers-1.json' ) ) ) ) ),
	'#lockers-1\.json$#' => array( 200, array( 'points' => array( array( 'id' => 'p1', 'name' => 'One', 'street' => 'Street 1', 'city' => 'Tartu', 'maxWeightKg' => 5 ), array( 'id' => 'p2', 'name' => 'Two', 'city' => 'Tallinn' ) ) ) ),
);
$cache = new MemoryStore();
$kept  = new MemoryStore();
$lists = new TerminalLists( 'https://lists.example/v1', $http, $cache, $kept );
check( 'networks of a country', $lists->networks( 'ee' ), array( 'lockers' => 'Lockers' ) );
check( 'a heavy parcel fits only the terminal without a weight limit', array_column( $lists->fitting( 'EE', 'lockers', array( array( 'quantity' => 1, 'weightKg' => 8 ) ) ), 'id' ), array( 'p2' ) );
check( 'a terminal by id, described', TerminalLists::describe( $lists->point( 'EE', 'lockers', 'p1' ) ), 'One, Street 1, Tartu' );
check( 'the index and list are read once', count( $http->asked ), 2 );
$http->answers = array( '#index#' => new ApiError( 'NETWORK', 'down' ) );
$cache->values = array();
check( 'unreachable files: the last index read is kept', ( new TerminalLists( 'https://lists.example/v1', $http, $cache, $kept ) )->networks( 'EE' ), array( 'lockers' => 'Lockers' ) );

// Price searches.
$http          = new ScriptedTransport();
$http->answers = array(
	'#POST .*/shipment-pricings$#'         => array( 201, array( 'data' => array( 'id' => 'pr1' ) ) ),
	'#POST .*/shipment-pricings/pr1/quotes#' => array( 200, array( 'data' => array( 'status' => 'completed', 'quotes' => array( array( 'id' => 'q1', 'sellPrice' => 290, 'currency' => 'EUR', 'deliveryPickupPoint' => array( 'id' => 'p1' ) ) ) ) ) ),
);
$api    = new ApiClient( 'https://api.example/api/v1', 'key', $http, 'Test/1.0' );
$search = new PriceSearch( $api, new MemoryStore() );
$result = $search->run( $request, 5 );
check( 'a search: its id and collection date with the quotes', array( $result['pricingId'], $result['pickupDate'], count( $result['quotes'] ) ), array( 'pr1', '2026-11-18', 1 ) );
$search->run( $request, 5 );
check( 'the same inquiry again comes from the store', count( $http->asked ), 2 );
check( 'a terminal Logillo delivers to', TerminalCheck::run( $search, $request, 'p1', 'EUR', 5 )['status'], TerminalCheck::AVAILABLE );
check( 'a terminal no quote names', TerminalCheck::run( $search, $request, 'p9', 'EUR', 5 )['status'], TerminalCheck::UNAVAILABLE );
$http->answers['#POST .*/shipment-pricings/pr1/quotes#'] = new ApiError( 'NETWORK', 'timed out', 0, true, '', array(), true );
$own = new PriceSearch( $api, new MemoryStore() );
check( 'a search still running after the wait: null, to rejoin', array( $own->run( $request, 1 ), $own->pending() ), array( null, true ) );
check( 'a contract check without an answer finds no answer', TerminalCheck::finding( TerminalCheck::run( $own, $request, 'p1', 'EUR', 1, false ) ), SyncPlan::NO_ANSWER );
$http->answers['#POST .*/shipment-pricings$#'] = array( 401, array( 'error' => array( 'code' => 'UNAUTHORIZED', 'message' => 'The API key is not valid.' ) ) );
try {
	( new PriceSearch( $api, new MemoryStore() ) )->run( $request, 1 );
	check( 'a refused inquiry throws', false, true );
} catch ( ApiError $e ) {
	check( 'a refused inquiry throws its code and message', $e->describe(), 'The API key is not valid. [UNAUTHORIZED]' );
}
try {
	( new ApiClient( 'https://api.example/api/v1', '', $http, 'Test/1.0', 'Paste the key in the settings.' ) )->own_company();
	check( 'no key throws', false, true );
} catch ( ApiError $e ) {
	check( 'no key: the plugin says where the key goes', $e->getMessage(), 'Paste the key in the settings.' );
}

// Refusals are told apart from no answer (0.2.0).
$http->answers['#POST .*/shipment-pricings$#'] = array( 422, array( 'error' => array( 'code' => 'VALIDATION_FAILED', 'message' => 'Request validation failed.', 'details' => array( array( 'field' => 'pickupPostalCode', 'reason' => 'Pickup postal code is required.' ) ) ) ) );
$refused = TerminalCheck::run( new PriceSearch( $api, new MemoryStore() ), $request, 'p1', 'EUR', 1, false );
check( 'a refused check is refused, with Logillo\'s reason', array( TerminalCheck::finding( $refused ), TerminalCheck::reason( $refused ) ), array( SyncPlan::REFUSED, 'Request validation failed. (pickupPostalCode: Pickup postal code is required.) [VALIDATION_FAILED]' ) );
$http->answers['#POST .*/shipment-pricings$#'] = new ApiError( 'NETWORK', 'down', 0, true );
check( 'an unreachable Logillo is no answer', TerminalCheck::finding( TerminalCheck::run( new PriceSearch( $api, new MemoryStore() ), $request, 'p1', 'EUR', 1, false ) ), SyncPlan::NO_ANSWER );
$http->answers['#POST .*/shipment-pricings$#'] = array( 429, array( 'error' => array( 'code' => 'RATE_LIMITED', 'message' => 'Too many requests.' ) ) );
check( 'too many requests is no answer, to try again', TerminalCheck::finding( TerminalCheck::run( new PriceSearch( $api, new MemoryStore() ), $request, 'p1', 'EUR', 1, false ) ), SyncPlan::NO_ANSWER );
$task = SyncPlan::tasks( array( array( 'id' => 1, 'name' => 'EE', 'countries' => array( 'EE', 'LV' ), 'keys' => array(), 'courier' => true ) ), array( 'EE' => array( 'n' => 'N' ), 'LV' => array( 'n' => 'N' ) ) )[1];
$task = SyncPlan::advance( $task, SyncPlan::REFUSED, 'Why.' );
check( 'a refusal ends the task at once, with its reason', array( $task['outcome'], $task['reason'], $task['next'] ), array( SyncPlan::REFUSED, 'Why.', 1 ) );
check( 'missing collection fields', PriceRequest::missing_pickup( array( 'pickup_street1' => 'S', 'pickup_city' => ' ', 'pickup_postcode' => '', 'pickup_country' => 'EE' ) ), array( 'pickup_city', 'pickup_postcode' ) );
check( 'a full collection address misses nothing', PriceRequest::missing_pickup( $settings ), array() );

// Settings rules (0.3.0).
check( 'the collection fields left blank, in order', SettingsRules::missing_collection( array( 'pickup_company' => 'A', 'pickup_phone' => ' ', 'pickup_country' => 'EE' ) ), array( 'pickup_contact_name', 'pickup_phone', 'pickup_street1', 'pickup_city', 'pickup_postcode' ) );
check( 'a full collection address misses nothing', SettingsRules::missing_collection( $settings ), array() );
list( $kept, $wrong ) = SettingsRules::check(
	array( 'pickup_company' => ' Shop ', 'pickup_phone' => 'call me', 'pickup_email' => 'not-mail', 'pickup_country' => 'xx', 'cutoff_time' => '9.30', 'pickup_from' => '17:00', 'pickup_to' => '09:00', 'handling_days' => '1,5', 'markup_percent' => '12,5', 'box_length' => '0', 'quote_timeout' => 'soon', 'courier_offer' => 'all' ),
	array( 'EE', 'LV' ),
	array( 'courier_offer' => array( 'tiers', 'cheapest' ) )
);
check( 'what passes is kept, trimmed and normalised', $kept, array( 'pickup_company' => 'Shop', 'cutoff_time' => '09:30', 'pickup_from' => '17:00', 'markup_percent' => '12.5' ) );
check(
	'what fails is not saved, each with its code',
	array_map( static function ( $e ) { return $e[0]; }, $wrong ),
	array( 'pickup_phone' => 'phone', 'pickup_email' => 'email', 'pickup_country' => 'country', 'pickup_to' => 'later', 'handling_days' => 'whole', 'quote_timeout' => 'whole', 'box_length' => 'range', 'courier_offer' => 'choice' )
);
check( 'a range error names the range', $wrong['box_length'][1], array( 'low' => 1, 'high' => 300 ) );
check( 'a required field left empty', SettingsRules::check( array( 'pickup_city' => '', 'api_key' => ' ' ), array( 'EE' ) )[1], array( 'api_key' => array( 'required', array() ), 'pickup_city' => array( 'required', array() ) ) );
check( 'phone numbers as people write them pass', SettingsRules::check( array( 'pickup_phone' => '+372 5555 5555' ), array() )[1], array() );

// Errors read from an answer, the carrier's reasons and the support reference (0.4.0).
$refusal = ApiError::from_response( array( 'status' => 422, 'body' => json_encode( array( 'error' => array( 'code' => 'CARRIER_REJECTED', 'message' => 'The carrier refused the booking.', 'requestId' => 'req-1', 'details' => array( array( 'field' => 'carrier', 'reason' => 'Postcode not served.' ), array( 'field' => 'packages', 'reason' => 'Required.' ) ) ) ) ) ) );
check( 'an answer\'s error: code, message, status, request id', array( $refusal->error_code, $refusal->getMessage(), $refusal->http_status, $refusal->request_id ), array( 'CARRIER_REJECTED', 'The carrier refused the booking.', 422, 'req-1' ) );
check( 'the carrier\'s reasons apart', $refusal->carrier_reasons(), array( 'Postcode not served.' ) );
check( 'the support reference: code, other fields, request id', $refusal->support_reference(), 'CARRIER_REJECTED (packages: Required.), request req-1' );
$invoice = new ApiError( 'CUSTOMS_INVOICE_REQUIRED', 'Needs an invoice.', 422, false, '', array( array( 'field' => 'documents', 'reason' => 'Attach your own invoice.' ) ) );
check( 'a document the carrier needs is its reason', array( $invoice->carrier_reasons(), $invoice->support_reference() ), array( array( 'Attach your own invoice.' ), 'CUSTOMS_INVOICE_REQUIRED' ) );
$plain = ApiError::from_response( array( 'status' => 404, 'body' => 'Not found' ) );
check( 'an answer without an envelope is named by its status', array( $plain->error_code, $plain->getMessage(), $plain->support_reference() ), array( 'HTTP_404', 'Logillo answered HTTP 404.', 'HTTP_404' ) );
$http->answers['#GET .*/label$#'] = array( 409, array( 'error' => array( 'code' => 'LABEL_NOT_AVAILABLE', 'message' => 'No label yet.' ) ) );
$label = $api->label( 'b1' );
check( 'a label answer that is no document is read by from_response', ApiError::from_response( $label )->error_code, 'LABEL_NOT_AVAILABLE' );

// A shop that changes region reads the new region's lists and quotes (0.5.0).
$http          = new ScriptedTransport();
$http->answers = array(
	'#one\.example/v1/index\.json$#' => array( 200, array( 'countries' => array( 'EE' => array( array( 'key' => 'demo', 'network' => 'Demo', 'points' => 1, 'file' => 'EE/demo.json' ) ) ) ) ),
	'#two\.example/v1/index\.json$#' => array( 200, array( 'countries' => array( 'EE' => array( array( 'key' => 'real', 'network' => 'Real', 'points' => 1, 'file' => 'EE/real.json' ) ) ) ) ),
);
$shared_cache = new MemoryStore();
$shared_kept  = new MemoryStore();
( new TerminalLists( 'https://one.example/v1', $http, $shared_cache, $shared_kept ) )->networks( 'EE' );
check( 'another region does not read the first one\'s cached index', ( new TerminalLists( 'https://two.example/v1', $http, $shared_cache, $shared_kept ) )->networks( 'EE' ), array( 'real' => 'Real' ) );
$http->answers = array( '#index#' => new ApiError( 'NETWORK', 'down' ) );
$shared_cache->values = array();
check( 'nor its kept index when the files are out of reach', ( new TerminalLists( 'https://three.example/v1', $http, $shared_cache, $shared_kept ) )->networks( 'EE' ), array() );
$http          = new ScriptedTransport();
$http->answers = array(
	'#POST .*/shipment-pricings$#'           => array( 201, array( 'data' => array( 'id' => 'pr1' ) ) ),
	'#POST .*/shipment-pricings/pr1/quotes#' => array( 200, array( 'data' => array( 'status' => 'completed', 'quotes' => array() ) ) ),
);
$shared = new MemoryStore();
( new PriceSearch( new ApiClient( 'https://dev.example/api/v1', 'key', $http, 'Test/1.0' ), $shared ) )->run( $request, 5 );
( new PriceSearch( new ApiClient( 'https://prod.example/api/v1', 'key', $http, 'Test/1.0' ), $shared ) )->run( $request, 5 );
check( 'another region prices the same cart again', count( $http->asked ), 4 );

fwrite( STDOUT, sprintf( "%d checks, %d failed\n", $checks, $failures ) );
exit( $failures ? 1 : 0 );
