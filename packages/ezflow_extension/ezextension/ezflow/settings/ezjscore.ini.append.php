<?php /*

[ezjscServer]
# The ezflow server functions need the ezjscore/call policy with this function
# (Setup, Roles: ezjscore / call, limitation FunctionList "ezflow").
FunctionList[]=ezflow

[ezjscServer_ezflow]
Class=eZFlowServerCallFunctions
# File=extension/ezflow/classes/ezflowservercallfunctions.php
# Every call (ezflow::getvaliditems, ezflow::onlineusers, ezflow::updateblockorder) needs
# the ezjscore/call policy with the function list "ezflow". Administrators have it. Give it
# to the editors' role for the block order of the page editor, and to the anonymous role
# only when a public page uses the gallery carousel or the online users block.
Functions[]=ezflow

*/ ?>
