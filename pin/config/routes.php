<?php

return  [
		'default' => ['type' => 'public', 'filters' => []],
		'login' => ['type' => 'public', 'filters' => []],
		'setup' => ['type' => 'public', 'filters' => []],
		'page' => ['type' => 'private', 'filters' => ['auth']]
	];
