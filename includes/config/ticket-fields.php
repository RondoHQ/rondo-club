<?php
/** Native field definitions for the private event catalogue and orders. */
return ( static function () {
	$fields                          = static function ( string $scope, array $types ): array {
		$result = [];
		foreach ( $types as $name => $type ) {
			$result[ $name ] = [
				'canonical_name' => $name,
				'storage_name'   => $name,
				'name'           => $name,
				'key'            => 'field_ticket_' . $scope . '_' . $name,
				'label'          => $name,
				'type'           => $type,
			];
		}
		return $result;
	};
	$event                           = $fields(
		'event',
		[
			'pin'            => 'true_false',
			'cash'           => 'true_false',
			'ideal'          => 'true_false',
			'location'       => 'text',
			'address'        => 'text',
			'contact'        => 'email',
			'info'           => 'textarea',
			'confirmation'   => 'textarea',
			'terms'          => 'textarea',
			'image'          => 'url',
			'account'        => 'text',
			'sales_start'    => 'text',
			'early_until'    => 'text',
			'first_deadline' => 'text',
			'limit'          => 'number',
			'minutes'        => 'number',
			'members_only'   => 'true_false',
			'combo'          => 'true_false',
			'coupons'        => 'repeater',
			'sessions'       => 'repeater',
			'revision'       => 'text',
		]
		);
	$event['coupons']['sub_fields']  = $fields(
		'coupon',
		[
			'code'    => 'text',
			'percent' => 'number',
			'uses'    => 'number',
			'start'   => 'text',
			'end'     => 'text',
		]
	);
	$event['sessions']['sub_fields'] = $fields(
		'session',
		[
			'code'         => 'text',
			'name'         => 'text',
			'scan_from'    => 'text',
			'scan_until'   => 'text',
			'entry_staff'  => 'text',
			'locker_staff' => 'text',
			'desk_staff'   => 'text',
			'program'      => 'textarea',
			'day'          => 'date_picker',
			'opens'        => 'text',
			'ends'         => 'text',
			'closes'       => 'text',
			'capacity'     => 'number',
			'door'         => 'number',
			'guests'       => 'number',
			'lockers'      => 'number',
			'early'        => 'number',
			'regular'      => 'number',
			'member_price' => 'number',
			'combo_price'  => 'number',
			'box'          => 'number',
			'locker_price' => 'number',
			'paused'       => 'true_false',
		]
		);
	$order                           = $fields(
		'order',
		[
			'coupon'         => 'text',
			'channel'        => 'text',
			'method'         => 'text',
			'operator'       => 'number',
			'buyer_user'     => 'number',
			'buyer'          => 'text',
			'email'          => 'email',
			'account'        => 'text',
			'expires'        => 'number',
			'total'          => 'number',
			'state'          => 'text',
			'mail_state'     => 'text',
			'invoice_id'     => 'number',
			'retention_hold' => 'true_false',
			'lines'          => 'repeater',
		]
		);
	$order['lines']['sub_fields']    = $fields(
		'line',
		[
			'session'  => 'text',
			'label'    => 'text',
			'kind'     => 'text',
			'quantity' => 'number',
			'price'    => 'number',
		]
		);
	return [
		'rondo_ticket_event' => [
			'kind'   => 'post',
			'fields' => $event,
		],
		'rondo_ticket_order' => [
			'kind'   => 'post',
			'fields' => $order,
		],
	];
} )();
