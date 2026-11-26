import React, { useEffect, useId, useRef } from 'react';

function Modal({ title, onClose, children, size = 'default', closeDisabled = false }) {
  const dialogRef = useRef(null);
  const titleId = useId();

  useEffect(() => {
    const dialog = dialogRef.current;
    if (dialog && !dialog.open) dialog.showModal();

    return () => {
      if (dialog?.open) dialog.close();
    };
  }, []);

  function fermer(event) {
    event.preventDefault();
    if (!closeDisabled) onClose();
  }

  return (
    <dialog
      ref={dialogRef}
      className={`app-modal app-modal-${size}`}
      aria-labelledby={titleId}
      onCancel={fermer}
      onClick={(event) => {
        if (event.target === dialogRef.current && !closeDisabled) onClose();
      }}
    >
      <header className="app-modal-header">
        <h2 id={titleId}>{title}</h2>
        <button
          type="button"
          className="app-modal-close"
          aria-label="Fermer"
          disabled={closeDisabled}
          onClick={onClose}
        >
          ×
        </button>
      </header>
      <div className="app-modal-content">{children}</div>
    </dialog>
  );
}

export default Modal;
