{{-- Ampel-Badge, erwartet $status (Client_user::STATUS_*) --}}
<span class="badge {{ ['green' => 'bg-green', 'yellow' => 'bg-amber', 'red' => 'bg-red'][$status] }}">{{ \App\Client_user::STATUS_LABELS[$status] }}</span>
