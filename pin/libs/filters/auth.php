<?php 

function auth(array &$request): bool
{
	if (session_get('is_logged_in') === null) {
		$request['message'] = 'Acceso restringido. Por favor, inicie sesión.';
		$request['status'] = 401;
        session_set('flash', $request['message']);
        redirect_to('/');
    }
    return true;
}
