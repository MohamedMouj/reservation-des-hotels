import React, { useState } from 'react';
import Modal from './Modal';

function ConfirmationModal({
  open,
  title = 'Confirmer l’action',
  message,
  confirmLabel = 'Confirmer',
  danger = false,
  onConfirm,
  onClose,
}) {
  const [busy, setBusy] = useState(false);

  if (!open) return null;

  async function confirmer() {
    setBusy(true);
    try {
      await onConfirm();
      onClose();
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal title={title} onClose={onClose} size="compact" closeDisabled={busy}>
      <p>{message}</p>
      <div className="app-modal-actions">
        <button type="button" className="button-secondary" disabled={busy} onClick={onClose}>
          Retour
        </button>
        <button
          type="button"
          className={danger ? 'button-danger' : ''}
          disabled={busy}
          onClick={confirmer}
        >
          {busy ? 'En cours…' : confirmLabel}
        </button>
      </div>
    </Modal>
  );
}

export default ConfirmationModal;
