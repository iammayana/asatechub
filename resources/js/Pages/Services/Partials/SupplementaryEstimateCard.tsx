import React from 'react';

interface Props {
  version: number;
}

export default function SupplementaryEstimateCard({ version }: Props) {
  return (
    <div style={{ backgroundColor: '#FEF3C7', border: '1px solid #FCD34D', borderRadius: '8px', padding: '14px 16px', margin: '16px 0', color: '#92400E' }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '6px' }}>
        <span style={{ fontSize: '18px' }}>⚠️</span>
        <strong style={{ fontSize: '15px' }}>Supplementary Estimate (v{version}) — Additional Authorization Required</strong>
      </div>
      <p style={{ margin: 0, fontSize: '13px', lineHeight: 1.5 }}>
        During active repair of your equipment, technicians identified a secondary or hidden fault requiring additional parts or labour.
        Under our strict anti-surprise policy, <strong>no extra work or charging occurs without your fresh approval</strong>.
        If you decline this supplement, only your originally authorized work will be completed at the original price.
      </p>
    </div>
  );
}
