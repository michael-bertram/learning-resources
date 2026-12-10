<?php
/**
 * Checks the pure helper functions (sanitizers, price parsing, anchors) without loading WordPress.
 * Run: php tests/pure-functions-test.php
 */
define( 'ABSPATH', '/tmp/' );
function add_action() {} function add_filter() {} function apply_filters( $t, $v ) { return $v; }
function __( $s ) { return $s; } function register_post_meta() {} function register_post_type() {}
function sanitize_title( $s ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $s ) ), '-' ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( $s ) ); }
function wp_trim_words( $t, $n, $m ) { $w = preg_split( '/\s+/', trim( $t ) ); return count( $w ) > $n ? implode( ' ', array_slice( $w, 0, $n ) ) . $m : $t; }
function sanitize_key( $s ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', $s ) ); }
$dir = dirname( __DIR__ ) . '/includes/';
require $dir . 'helpers.php'; require $dir . 'tutorials-workshops.php'; require $dir . 'ai/schema.php';
$fail = 0;
function check( $label, $got, $want ) { global $fail; if ( $got !== $want ) { $fail++; echo "FAIL $label: got " . var_export( $got, true ) . ' want ' . var_export( $want, true ) . "\n"; } else { echo "ok   $label\n"; } }
check( 'datetime valid', learning_resources_sanitize_datetime( '2027-01-14T10:00' ), '2027-01-14T10:00' );
check( 'datetime bad month', learning_resources_sanitize_datetime( '2027-13-01T10:00' ), '' );
check( 'datetime junk', learning_resources_sanitize_datetime( 'tomorrow' ), '' );
check( 'datetime non-string', learning_resources_sanitize_datetime( array() ), '' );
check( 'tz valid', learning_resources_sanitize_timezone( 'Europe/London' ), 'Europe/London' );
check( 'tz invalid', learning_resources_sanitize_timezone( 'Mars/Base' ), '' );
check( 'status ok', learning_resources_sanitize_workshop_status( 'waitlist' ), 'waitlist' );
check( 'status bad', learning_resources_sanitize_workshop_status( 'nope' ), 'open' );
check( 'format bad', learning_resources_sanitize_workshop_format( 'x' ), 'online' );
check( 'price usd thousands', learning_resources_parse_price( '$1,200' ), array( 'price' => '1200', 'priceCurrency' => 'USD' ) );
check( 'price gbp', learning_resources_parse_price( '£45' ), array( 'price' => '45', 'priceCurrency' => 'GBP' ) );
check( 'price code', learning_resources_parse_price( 'EUR 30.50' ), array( 'price' => '30.50', 'priceCurrency' => 'EUR' ) );
check( 'price free', learning_resources_parse_price( 'Free' ), array() );
check( 'price no currency', learning_resources_parse_price( '45' ), array() );
check( 'anchor', learning_resources_step_anchor( array( 'title' => 'Sign a token' ), 1 ), 'step-2-sign-a-token' );
check( 'anchor fallback', learning_resources_step_anchor( array( 'title' => '' ), 0 ), 'step-1-step-1' );
check( 'step title fallback', learning_resources_step_title( array(), 2 ), 'Step 3' );
check( 'prune keeps zero', learning_resources_schema_prune( array( 'a' => 0, 'b' => '', 'c' => array(), 'd' => array( 'e' => null, 'f' => 'x' ) ) ), array( 'a' => 0, 'd' => array( 'f' => 'x' ) ) );
check( 'prune reindexes lists', json_encode( learning_resources_schema_prune( array( 'teaches' => array( 'a', '', 'b' ) ) ) ), '{"teaches":["a","b"]}' );
check( 'step text fallback', learning_resources_schema_step_text( array( 'title' => 'T', 'content' => '' ), 0 ), 'T' );
check( 'step text strips', learning_resources_schema_step_text( array( 'title' => 'T', 'content' => "<p>Do  this</p>\n<p>now</p>" ), 0 ), 'Do this now' );
check( 'sanitize steps', learning_resources_sanitize_tutorial_steps( 'x' ), array() );
check( 'one line', learning_resources_one_line( "<b>a</b>\n b   c", 2 ), 'a b…' );
echo $fail ? "$fail FAILED\n" : "all passed\n";
exit( $fail ? 1 : 0 );
