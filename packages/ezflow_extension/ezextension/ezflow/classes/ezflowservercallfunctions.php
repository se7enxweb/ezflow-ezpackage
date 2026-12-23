<?php

/**
 * Implements methods called remotely by sending XHR calls
 *
 */
class eZFlowServerCallFunctions
{
    /**
     * Returns statistics about users which are currently online
     *
     * @param mixed $args
     * @return array
     */
    public static function onlineUsers( $args )
    {
        $result = array();

        $result['logged_in_count'] = eZFunctionHandler::execute( 'user', 'logged_in_count', array() );
        $result['anonymous_count'] = eZFunctionHandler::execute( 'user', 'anonymous_count', array() );

        return $result;
    }

    /**
     * The most items one getValidItems call returns
     */
    const MAX_LIMIT = 50;

    /**
     * The block id, offset and limit of a getValidItems request, checked: the block id must have the form of a
     * block id (eZFlowPool::isValidBlockID()), offset and limit are integers within bounds.
     *
     * @param mixed $blockID
     * @param mixed $offset
     * @param mixed $limit
     * @return array|false array( block_id, offset, limit ), or false when the block id is no block id
     */
    public static function validItemsRequest( $blockID, $offset, $limit )
    {
        if ( !eZFlowPool::isValidBlockID( $blockID ) )
            return false;

        $offset = is_scalar( $offset ) && is_numeric( $offset ) ? (int)$offset : 0;
        $limit = is_scalar( $limit ) && is_numeric( $limit ) ? (int)$limit : self::MAX_LIMIT;

        return array(
            'block_id' => $blockID,
            'offset' => max( 0, min( $offset, 10000 ) ),
            'limit' => max( 1, min( $limit, self::MAX_LIMIT ) ),
        );
    }

    /**
     * Returns block item XHTML
     *
     * Only for a block that exists, is not removed, and sits on a node the current user may read.
     *
     * @param mixed $args
     * @return array
     */
    public static function getValidItems( $args )
    {
        $http = eZHTTPTool::instance();

        $request = self::validItemsRequest(
            $http->postVariable( 'block_id', null ),
            $http->postVariable( 'offset', 0 ),
            $http->postVariable( 'limit', self::MAX_LIMIT )
        );
        if ( $request === false )
            return array();

        $blockID = $request['block_id'];
        $offset = $request['offset'];
        $limit = $request['limit'];

        // The block must exist, and its node must be readable by the current user
        $db = eZDB::instance();
        $rows = $db->arrayQuery(
            "SELECT node_id FROM ezm_block WHERE id='" . $db->escapeString( $blockID ) . "' AND ( is_removed IS NULL OR is_removed=0 )",
            array( 'limit' => 1 )
        );
        if ( empty( $rows ) )
            return array();
        $blockNode = eZContentObjectTreeNode::fetch( (int)$rows[0]['node_id'] );
        if ( !$blockNode instanceof eZContentObjectTreeNode || !$blockNode->canRead() )
            return array();

        $tpl = eZTemplate::factory();
        $result = array();

        $validNodes = eZFlowPool::validNodes( $blockID );
        $counter = 0;
        foreach( $validNodes as $validNode )
        {
            if ( !$validNode->attribute( 'can_read' ) )
                continue;
            $counter++;

            if ( $counter <= $offset )
                continue;

            $tpl->setVariable('node', $validNode);
            $tpl->setVariable('view', 'block_item');
            $tpl->setVariable('image_class', 'blockgallery1');
            $content = $tpl->fetch('design:node/view/view.tpl');

            $result[] = $content;

            if ( count( $result ) >= $limit )
                break;
        }

        return $result;
    }

    /**
     * Update blocks order based on AJAX data send after D&D operation is finished
     *
     * @param mixed $args
     * @return array
     */
    public static function updateblockorder( $args )
    {
        $http = eZHTTPTool::instance();

        $contentObjectAttributeID = (int)$http->postVariable( 'contentobject_attribute_id', 0 );
        $version =(int)$http->postVariable( 'version', 0 );
        $zoneID = $http->postVariable( 'zone', '' );
        $blockOrder = $http->postVariable( 'block_order', array() );

        $contentObjectAttribute = eZContentObjectAttribute::fetch( $contentObjectAttributeID, $version );
        if ( !$contentObjectAttribute instanceof eZContentObjectAttribute )
        {
            return array();
        }
        $contentObject = $contentObjectAttribute->attribute( 'object' );
        if ( !$contentObject->attribute( 'can_edit' ) )
        {
            return array();
        }

        // checking that the version is a draft and belongs to the current user
        $contentVersion = $contentObjectAttribute->attribute( 'object_version' );
        if ( $contentVersion->attribute( 'status' ) != eZContentObjectVersion::STATUS_DRAFT &&
                $contentVersion->attribute( 'status' ) != eZContentObjectVersion::STATUS_INTERNAL_DRAFT
           )
        {
            return array();
        }
        if ( $contentVersion->attribute( 'creator_id' ) != eZUser::currentUserID() )
        {
            return array();
        }

        $sortArray = array();
        foreach ( $blockOrder as $blockID )
        {
            $idArray = explode('_', $blockID);

            if ( isset( $idArray[1]) )
                $sortArray[] = $idArray[1];
        }

        if ( $contentObjectAttribute )
            $page = $contentObjectAttribute->content();
        if ( $page )
            $zone = $page->getZone( $zoneID );
        if ( $zone )
            $zone->sortBlocks( $sortArray );

        $contentObjectAttribute->setContent( $page );
        $contentObjectAttribute->store();

        return array();
    }
}

?>
