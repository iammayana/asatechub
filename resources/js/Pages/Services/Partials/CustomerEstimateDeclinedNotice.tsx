import React from 'react';

interface Props {
  feeAssessment: {
    amount_kobo: number;
    status: string;
    waiver_reason?: string | null;
  } | null;
}

export default function CustomerEstimateDeclinedNotice({ feeAssessment }: Props) {
  if (!feeAssessment) {
    return (
      <div className="fee-obligation-notice">
        <strong>Repair Quotation Declined:</strong> Repair work has stopped. You may arrange to collect your equipment from our Kaduna service center during regular business hours.
      </div>
    );
  }

  const feeNaira = feeAssessment.amount_kobo / 100;

  if (feeAssessment.status === 'waived') {
    return (
      <div style={{ backgroundColor: '#F0FDF4', border: '1px solid #BBF7D0', borderRadius: '8px', padding: '16px', marginTop: '16px', color: '#166534' }}>
        <h4 style={{ margin: '0 0 6px', fontSize: '15px' }}>✓ Diagnostic Fee Waived by ASATECHUB</h4>
        <p style={{ margin: 0, fontSize: '13px', lineHeight: 1.5 }}>
          The diagnostic fee for this equipment has been waived ({feeAssessment.waiver_reason || 'Goodwill waiver'}). Your device is ready for collection with ₦0 fee balance.
        </p>
      </div>
    );
  }

  if (feeAssessment.status === 'no_charge' || feeNaira <= 0) {
    return (
      <div style={{ backgroundColor: '#F0FDF4', border: '1px solid #BBF7D0', borderRadius: '8px', padding: '16px', marginTop: '16px', color: '#166534' }}>
        <h4 style={{ margin: '0 0 6px', fontSize: '15px' }}>No Charges Due</h4>
        <p style={{ margin: 0, fontSize: '13px', lineHeight: 1.5 }}>
          No diagnostic fee applies to this job. You may collect your equipment during workshop hours.
        </p>
      </div>
    );
  }

  return (
    <div className="fee-obligation-notice">
      <h4 style={{ margin: '0 0 6px', fontSize: '15px', color: '#92400E' }}>
        Diagnostic Bench Fee Obligation: ₦{feeNaira.toLocaleString()}
      </h4>
      <p style={{ margin: '0 0 8px', fontSize: '13px', lineHeight: 1.5 }}>
        In accordance with the service terms acknowledged during physical intake, declining a viable repair estimate activates the disclosed diagnostic bench inspection fee.
      </p>
      <div style={{ backgroundColor: '#FFFFFF', border: '1px solid #FDE68A', borderRadius: '6px', padding: '10px 12px', fontSize: '13px', color: '#0F172A' }}>
        <strong>Payment Instructions:</strong> Please transfer <strong>₦{feeNaira.toLocaleString()}</strong> to ASATECHUB using your service reference as narration. Once staff verify the transfer, your device will be released for collection.
      </div>
    </div>
  );
}
