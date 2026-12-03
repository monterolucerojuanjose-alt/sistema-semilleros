@props(['url'])
{{--
    Encabezado de todos los correos (corrección 2 de los jurados): logo oficial
    de la Universidad Mariana sobre una tarjeta blanca con franja azul.

    El logo va INCRUSTADO en el correo («cid:logo-umariana»), no enlazado a
    una dirección web: así se ve aunque el sistema corra en 127.0.0.1, que
    Gmail no puede alcanzar. Lo adjunta App\Listeners\IncrustarLogosEnCorreo.
    El texto alternativo (alt) aparece si el cliente bloquea las imágenes.
--}}
<tr>
<td class="header" align="center">
<table class="header-card" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation" style="background-color: #ffffff; border-top: 6px solid #004E9D; border-radius: 10px 10px 0 0;">
<tr>
<td class="header-logo" align="center" style="padding: 26px 24px 16px 24px; text-align: center;">
<a href="{{ $url }}" style="display: inline-block; text-decoration: none;">
<img src="cid:logo-umariana" width="220" height="86" alt="Universidad Mariana" style="display: block; width: 220px; height: auto; border: 0; margin: 0 auto; color: #004E9D; font-size: 20px; font-weight: bold;">
</a>
</td>
</tr>
<tr>
<td class="header-subtitulo" align="center" style="color: #004E9D; font-size: 12px; font-weight: bold; letter-spacing: 1.5px; padding: 0 24px 18px 24px; text-align: center; text-transform: uppercase; border-bottom: 1px solid #e2e8f0;">
{{ $slot }}
</td>
</tr>
</table>
</td>
</tr>
