{{-- Herdruk, vervanging of nalevering: reden en het bericht van de admin --}}
@if($shipment?->isReship())
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#fff7ed" style="background: #fff7ed; border-radius: 14px; margin-bottom: 25px; border: 1px solid #fdba74;">
        <tr>
            <td style="padding: 20px 22px;">
                <p style="color: #c2410c; font-size: 11px; text-transform: uppercase; letter-spacing: 1.5px; margin: 0 0 8px; font-weight: 700;">{{ $shipment->ordinal }} zending{{ $shipment->reason_label && $shipment->reason !== 'anders' ? ' · ' . $shipment->reason_label : '' }}</p>
                @if($shipment->customer_message)
                    <p style="color: #431407; font-size: 15px; margin: 0; line-height: 1.7;">{!! nl2br(e($shipment->customer_message)) !!}</p>
                @endif
            </td>
        </tr>
    </table>
@endif
