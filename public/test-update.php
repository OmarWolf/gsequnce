<?php
// test-update.php
$data = [
    'sequence_id' => '1',
    'site_id' => '1',
    'client_id' => '1',
    'decortiqueur_id' => '1',
    'titre_ouvrage' => 'Test Update',
    'type_ouvrage' => 'Type',
    'assemblage' => 'Assemblage',
    'production_date' => '2024-01-15',
    'livraison_date' => '2024-01-20',
    'point_date' => '2024-01-18',
    'pds_fabrication' => '100',
    'pds_facturation' => '100',
    'etat_sequence' => '10',
    'a_liver' => 'Yes',
    'numero_pesage' => '123',
    'dossier_numro' => '456',
    'code_chantier' => 'CH001',
    'chantier' => 'Chantier Test'
];

$ch = curl_init('http://localhost/yourproject/api/sequences/update.php');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HEADER, false);

$response = curl_exec($ch);
echo $response;
curl_close($ch);