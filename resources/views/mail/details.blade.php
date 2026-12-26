<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size: 15px; line-height: 1.5;">
    @foreach ($details as $label => $value)
        <tr>
            <td width="80" valign="top" style="padding: 4px 0; color: #52525b;">{{ $label }}</td>
            <td valign="top" style="padding: 4px 0; font-weight: bold;">{{ $value }}</td>
        </tr>
    @endforeach
</table>
