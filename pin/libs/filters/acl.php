<?php

function acl(array &$request): bool
{
	if (!has_permission($request['page'], $request['action'])) {
		$request['message'] = 'Acceso restringido. Sin permisos!';
		$request['status'] = 403;
        session_set('flash', $request['message']);
        redirect_to('/');
    }
    return true;
}
