<?php
/**
 * The block id of the pool queries and the ezflow::getvaliditems request: only an id of the form ezflow writes
 * (32 hexadecimal characters) reaches a query, and it is escaped there. Runs without the kernel: eZDB and the
 * other kernel classes the pool uses are replaced by stubs that record the SQL text.
 *
 * Run directly with:
 *   php tests/ezflowpoolblockidtest.php
 *
 *  BI-01 - isValidBlockID accepts the md5 form only (no quote, no array, no other length or case)
 *  BI-02 - waitingItems, validItems, archivedItems and validNodes send no query for an id that is no block id
 *  BI-03 - a valid id reaches the query escaped, inside its quotes
 *  BI-04 - validItemsRequest: false for a hostile id; offset and limit are integers within bounds
 *  BI-05 - the ezjscore settings name the ezflow function list and require it for [ezjscServer_ezflow]
 *  BI-06 - no ezflow source builds a query with an unescaped block id
 */

$failures = 0;
function biCheck( $ok, $message )
{
    global $failures;
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $message\n";
    if ( !$ok )
        $failures++;
}

class eZDB
{
    public static $queries = array();
    private static $instance;
    public static function instance()
    {
        if ( !self::$instance )
            self::$instance = new eZDB();
        return self::$instance;
    }
    public function escapeString( $s )
    {
        return str_replace( array( '\\', "'" ), array( '\\\\', "''" ), (string)$s );
    }
    public function arrayQuery( $sql, $params = array() )
    {
        self::$queries[] = $sql;
        return array();
    }
    public function query( $sql )
    {
        self::$queries[] = $sql;
        return true;
    }
}
class eZINI
{
    public static function instance( $file = 'site.ini' ) { return new eZINI(); }
    public function variable( $group, $name ) { return 'false'; }
}
class eZContentLanguage
{
    public static function languagesSQLFilter( $table ) { return '1=1'; }
}

$root = dirname( __DIR__ );
require $root . '/classes/ezflowpool.php';
require $root . '/classes/ezflowservercallfunctions.php';

$valid = md5( 'block' );
$hostile = array(
    "x' UNION SELECT node_id FROM ezcontentobject_tree WHERE node_id=2 AND (1=1) /*",
    "x'; UPDATE ezuser SET login='admin_x' WHERE login='admin'; --",
    "x' AND '1'='1",
    strtoupper( $valid ),
    substr( $valid, 0, 31 ),
    $valid . 'a',
    $valid . "\n",
    '',
    null,
    123,
    array( $valid ),
);

// BI-01
biCheck( eZFlowPool::isValidBlockID( $valid ), 'BI-01 an md5 block id is valid' );
$accepted = array();
foreach ( $hostile as $id )
    if ( eZFlowPool::isValidBlockID( $id ) )
        $accepted[] = var_export( $id, true );
biCheck( empty( $accepted ), 'BI-01 no other value is a block id' . ( $accepted ? ': ' . implode( ', ', $accepted ) : '' ) );

// BI-02
eZDB::$queries = array();
$results = array();
foreach ( $hostile as $id )
{
    $results[] = eZFlowPool::waitingItems( $id );
    $results[] = eZFlowPool::validItems( $id );
    $results[] = eZFlowPool::archivedItems( $id );
    $results[] = eZFlowPool::validNodes( $id );
}
biCheck( empty( eZDB::$queries ), 'BI-02 no query for an id that is no block id (' . count( eZDB::$queries ) . ' sent)' );
biCheck( $results === array_fill( 0, count( $hostile ) * 4, array() ), 'BI-02 every pool function answers an empty list' );

// BI-03
eZDB::$queries = array();
eZFlowPool::waitingItems( $valid );
eZFlowPool::validItems( $valid );
eZFlowPool::archivedItems( $valid );
eZFlowPool::validNodes( $valid );
$quoted = 0;
foreach ( eZDB::$queries as $sql )
    if ( strpos( $sql, "block_id='$valid'" ) !== false )
        $quoted++;
biCheck( count( eZDB::$queries ) === 4 && $quoted === 4, 'BI-03 a valid id reaches each of the 4 queries inside its quotes' );

// BI-04
$bad = 0;
foreach ( $hostile as $id )
    if ( eZFlowServerCallFunctions::validItemsRequest( $id, 0, 3 ) !== false )
        $bad++;
biCheck( $bad === 0, 'BI-04 validItemsRequest refuses every hostile id' );
$r = eZFlowServerCallFunctions::validItemsRequest( $valid, '3', '3' );
biCheck( $r === array( 'block_id' => $valid, 'offset' => 3, 'limit' => 3 ), 'BI-04 offset and limit become integers' );
$r = eZFlowServerCallFunctions::validItemsRequest( $valid, "1 OR 1=1", array( 1 ) );
biCheck( $r['offset'] === 0 && $r['limit'] === eZFlowServerCallFunctions::MAX_LIMIT, 'BI-04 a non-numeric offset or limit falls back to the default' );
$r = eZFlowServerCallFunctions::validItemsRequest( $valid, -5, 100000 );
biCheck( $r['offset'] === 0 && $r['limit'] === eZFlowServerCallFunctions::MAX_LIMIT, 'BI-04 offset and limit are bounded' );
$r = eZFlowServerCallFunctions::validItemsRequest( $valid, 0, 0 );
biCheck( $r['limit'] === 1, 'BI-04 the limit is at least 1' );

// BI-05
$ini = file_get_contents( $root . '/settings/ezjscore.ini.append.php' );
biCheck( (bool)preg_match( '/\[ezjscServer\][^\[]*^FunctionList\[\]=ezflow$/m', $ini ), 'BI-05 [ezjscServer] FunctionList[]=ezflow' );
biCheck( (bool)preg_match( '/\[ezjscServer_ezflow\][^\[]*^Functions\[\]=ezflow$/m', $ini ), 'BI-05 [ezjscServer_ezflow] Functions[]=ezflow' );

// BI-06: a quoted block or overflow id in the SQL text must be an escaped variable
$unsafe = array();
$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file )
{
    $path = substr( (string)$file, strlen( $root ) + 1 );
    if ( substr( $path, -4 ) !== '.php' || strpos( $path, 'tests/' ) === 0 || strpos( $path, 'vendor/' ) === 0 )
        continue;
    foreach ( file( (string)$file ) as $n => $line )
    {
        // block_id='$x' / id='$x' / moved_to='$x' / VALUES ('$x' with a variable that is not an escaped one
        if ( preg_match_all( "/(?:block_id|\bid|moved_to|VALUES \()\s*=?\s*'\\$(\w+)'/", $line, $m ) )
            foreach ( $m[1] as $var )
                if ( !in_array( $var, array( 'escapedBlockID', 'escapedOverflowID' ), true ) )
                    $unsafe[] = "$path:" . ( $n + 1 ) . " \$$var";
        // ... id='" . $something . "' where the expression is not escaped or cast
        if ( preg_match_all( "/(?:block_id|\bid|zone_id|node_id|object_id)\s*=\s*'\"\s*\.\s*([^.]+?)\s*\.\s*\"'/", $line, $m ) )
            foreach ( $m[1] as $expr )
                if ( strpos( $expr, 'escapeString' ) === false && strpos( $expr, '(int)' ) !== 0 && !preg_match( '/^\$(escaped\w*|fetchParams)$/', $expr ) )
                    $unsafe[] = "$path:" . ( $n + 1 ) . " $expr";
    }
}
biCheck( empty( $unsafe ), 'BI-06 no query with an unescaped id' . ( $unsafe ? ":\n  " . implode( "\n  ", $unsafe ) : '' ) );

echo $failures ? "FAIL: $failures check(s) failed\n" : "PASS: every check passed\n";
exit( $failures ? 1 : 0 );
