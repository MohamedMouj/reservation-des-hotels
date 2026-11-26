import React, { useEffect, useState } from 'react';
import GestionHotelsService from '../../services/GestionHotels';
import messageErreur from '../../services/messageErreur';
import ConfirmationModal from '../ConfirmationModal';

function PhotoGalleryManager({ hotelId, roomId = null, initialPhotos = [] }) {
  const [photos, setPhotos] = useState(initialPhotos);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [photoASupprimer, setPhotoASupprimer] = useState(null);

  useEffect(() => {
    setPhotos(initialPhotos);
  }, [initialPhotos]);

  async function mettreAJour(operation) {
    try {
      setError('');
      setBusy(true);
      setPhotos(await operation());
    } catch (requestError) {
      setError(messageErreur(requestError, 'La galerie n’a pas pu être mise à jour.'));
    } finally {
      setBusy(false);
    }
  }

  async function televerser(event) {
    const files = Array.from(event.target.files || []);
    if (files.length === 0) return;

    await mettreAJour(() => roomId
      ? GestionHotelsService.televerserPhotosChambre(hotelId, roomId, files)
      : GestionHotelsService.televerserPhotosHotel(hotelId, files));
    event.target.value = '';
  }

  function definirCouverture(photoId) {
    return mettreAJour(() => roomId
      ? GestionHotelsService.definirCouvertureChambre(hotelId, roomId, photoId)
      : GestionHotelsService.definirCouvertureHotel(hotelId, photoId));
  }

  function supprimer(photo) {
    setPhotoASupprimer(photo);
  }

  async function confirmerSuppression() {
    if (!photoASupprimer) return;
    await mettreAJour(() => roomId
      ? GestionHotelsService.supprimerPhotoChambre(hotelId, roomId, photoASupprimer.id)
      : GestionHotelsService.supprimerPhotoHotel(hotelId, photoASupprimer.id));
    setPhotoASupprimer(null);
  }

  function deplacer(index, offset) {
    const nextIndex = index + offset;
    if (nextIndex < 0 || nextIndex >= photos.length) return;

    const reordered = [...photos];
    [reordered[index], reordered[nextIndex]] = [reordered[nextIndex], reordered[index]];
    return mettreAJour(() => roomId
      ? GestionHotelsService.reordonnerPhotosChambre(hotelId, roomId, reordered.map((photo) => photo.id))
      : GestionHotelsService.reordonnerPhotosHotel(hotelId, reordered.map((photo) => photo.id)));
  }

  return (
    <section className="photo-gallery-manager">
      <h3>{roomId ? 'Photos de la chambre' : 'Photos de l’hôtel'}</h3>
      <label>
        Ajouter des photos (JPEG, PNG ou WebP, 5 Mo maximum chacune)
        <input
          type="file"
          accept="image/jpeg,image/png,image/webp"
          multiple
          disabled={busy}
          onChange={televerser}
        />
      </label>
      {error && <p className="feedback feedback-error" role="alert">{error}</p>}
      {photos.length === 0 ? (
        <p className="feedback">Aucune photo téléversée.</p>
      ) : (
        <div className="photo-gallery-grid">
          {photos.map((photo, index) => (
            <article className="photo-gallery-item" key={photo.id}>
              <img
                src={GestionHotelsService.getPhotoUrl(photo.path)}
                alt={`${roomId ? 'Chambre' : 'Hôtel'} ${index + 1}`}
              />
              {photo.is_cover && <strong>Couverture</strong>}
              <div className="button-row">
                {!photo.is_cover && (
                  <button type="button" disabled={busy} onClick={() => definirCouverture(photo.id)}>
                    Choisir comme couverture
                  </button>
                )}
                <button type="button" className="button-secondary" disabled={busy || index === 0} onClick={() => deplacer(index, -1)}>
                  Monter
                </button>
                <button type="button" className="button-secondary" disabled={busy || index === photos.length - 1} onClick={() => deplacer(index, 1)}>
                  Descendre
                </button>
                <button type="button" className="button-danger" disabled={busy} onClick={() => supprimer(photo)}>
                  Supprimer
                </button>
              </div>
            </article>
          ))}
        </div>
      )}
      <ConfirmationModal
        open={Boolean(photoASupprimer)}
        title="Supprimer cette photo ?"
        message="Cette photo sera retirée de la galerie."
        confirmLabel="Supprimer"
        danger
        onConfirm={confirmerSuppression}
        onClose={() => setPhotoASupprimer(null)}
      />
    </section>
  );
}

export default PhotoGalleryManager;
