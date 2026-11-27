@props(['url', 'logo' => null])
{{-- Logo de la plataforma (o el de la marca del correo). PNG: los clientes de correo no muestran SVG. --}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ asset($logo ?: config('mail-branding.header_logo')) }}" alt="{{ trim(strip_tags($slot)) }}" height="60" style="height: 60px; max-height: 60px; width: auto; border: 0;">
</a>
</td>
</tr>
