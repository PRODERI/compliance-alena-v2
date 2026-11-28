@props(['url', 'logo' => null])
{{-- Logo de la plataforma (o el de la marca del correo) y debajo la franja del semáforo con los colores del logo. PNG: los clientes de correo no muestran SVG. --}}
@php($colors = config('branding.colors'))
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ asset($logo ?: config('mail-branding.header_logo')) }}" alt="{{ trim(strip_tags($slot)) }}" height="56" style="height: 56px; max-height: 56px; width: auto; border: 0;">
</a>
<table role="presentation" align="center" width="120" cellpadding="0" cellspacing="0" style="margin: 14px auto 0; border-collapse: collapse;">
<tr>
<td width="40" height="4" style="background-color: {{ $colors['green'] }}; font-size: 0; line-height: 0;">&nbsp;</td>
<td width="40" height="4" style="background-color: {{ $colors['yellow'] }}; font-size: 0; line-height: 0;">&nbsp;</td>
<td width="40" height="4" style="background-color: {{ $colors['red'] }}; font-size: 0; line-height: 0;">&nbsp;</td>
</tr>
</table>
</td>
</tr>
