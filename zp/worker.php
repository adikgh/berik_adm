<? // 2026-12-20: Жұмысшы қосу/өзгерту енді /team/ бетіндегі поп-ап
	$id = (int)@$_GET['id'];
	header('location: /team/'.($id ? '?w='.$id : '?add=1')); exit;
