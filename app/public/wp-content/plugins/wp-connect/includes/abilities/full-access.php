<?php
defined( 'ABSPATH' ) || exit;

/**
 * Full Access mode only: run any PHP inside WordPress.
 * Logged on the Activity screen. There is no automatic undo for this.
 */
WPC_Abilities::register(
	array(
		'name'         => 'run_php',
		'label'        => 'Run PHP (Full Access)',
		'category'     => 'full_access',
		'writes'       => true,
		'risky'        => true,
		'modes'        => array( 'full' ),
		'agent'        => false,
		'description'  => 'Full Access mode: run PHP code inside WordPress with every WordPress function available. Send code without the <?php tag; use "return" to send a value back (echo output is captured too). Prefer a specific ability when one exists, because those back up and can be undone; this one can\'t be undone automatically. Explain what the code does in purpose, it is shown to the owner.',
		'input_schema' => array(
			'type'       => 'object',
			'properties' => array(
				'code'    => array( 'type' => 'string' ),
				'purpose' => array( 'type' => 'string', 'description' => 'One line, plain English: what this does.' ),
			),
			'required'   => array( 'code', 'purpose' ),
		),
		'callback'     => function ( $input ) {
			if ( 'full' !== WPC_Plugin::mode() ) {
				throw new WPC_Ability_Error( 'Full Access is turned off.' );
			}
			$code = preg_replace( '/^\s*<\?php\s*/i', '', (string) $input['code'] );
			$lint = WPC_Abilities::lint( $code );
			if ( $lint ) {
				throw new WPC_Ability_Error( $lint );
			}
			ob_start();
			try {
				$fn     = eval( 'return function() { ' . "\n" . $code . "\n" . ' };' ); // phpcs:ignore -- Full Access mode, enabled by the owner.
				$return = $fn();
			} finally {
				$output = ob_get_clean();
			}
			return array(
				'purpose' => sanitize_text_field( $input['purpose'] ),
				'return'  => $return,
				'output'  => WPC_Abilities::clip( $output, 50000 ),
			);
		},
	)
);
