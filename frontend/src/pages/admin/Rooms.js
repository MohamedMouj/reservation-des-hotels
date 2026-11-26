import React, { useCallback, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import GestionHotelsService from '../../services/GestionHotels';
import messageErreur from '../../services/messageErreur';
import PhotoGalleryManager from '../../components/admin/PhotoGalleryManager';
import Modal from '../../components/Modal';
import ConfirmationModal from '../../components/ConfirmationModal';

const chambreInitiale = {
  type: 'Standard',
  numero: '',
  capacite: '1',
  tarif_nuit: '',
  estDisponible: true,
};

function AdminRooms() {
  const { hotelId } = useParams();
  const [hotel, setHotel] = useState(null);
  const [formData, setFormData] = useState(chambreInitiale);
  const [chambreEditee, setChambreEditee] = useState(null);
  const [formulaireOuvert, setFormulaireOuvert] = useState(false);
  const [confirmationEnregistrement, setConfirmationEnregistrement] = useState(false);
  const [chambreASupprimer, setChambreASupprimer] = useState(null);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [formError, setFormError] = useState('');
  const [message, setMessage] = useState('');

  const chargerHotel = useCallback(async () => {
    try {
      const hotelCharge = await GestionHotelsService.getHotelAdmin(hotelId);
      setHotel(hotelCharge);
      return hotelCharge;
    } catch (requestError) {
      setError(messageErreur(requestError, 'Impossible de charger cet hôtel.'));
      return null;
    } finally {
      setLoading(false);
    }
  }, [hotelId]);

  useEffect(() => {
    chargerHotel();
  }, [chargerHotel]);

  function modifierChamp(event) {
    const { name, value, type, checked } = event.target;
    setFormData((current) => ({ ...current, [name]: type === 'checkbox' ? checked : value }));
  }

  function commencerModification(chambre) {
    setChambreEditee(chambre);
    setFormulaireOuvert(true);
    setFormError('');
    setFormData({
      type: chambre.type,
      numero: String(chambre.numero),
      capacite: String(chambre.capacite),
      tarif_nuit: String(chambre.tarif_nuit),
      estDisponible: Boolean(chambre.estDisponible),
    });
  }

  function annulerModification() {
    setChambreEditee(null);
    setFormData(chambreInitiale);
    setFormulaireOuvert(false);
    setConfirmationEnregistrement(false);
  }

  function ouvrirAjout() {
    setChambreEditee(null);
    setFormData(chambreInitiale);
    setFormError('');
    setFormulaireOuvert(true);
  }

  function demanderEnregistrement(event) {
    event.preventDefault();
    setFormError('');
    setConfirmationEnregistrement(true);
  }

  async function enregistrer() {
    const enEdition = Boolean(chambreEditee);

    try {
      setSaving(true);
      const donnees = {
        ...formData,
        capacite: Number(formData.capacite),
      };
      if (enEdition) {
        await GestionHotelsService.modifierChambre(hotelId, chambreEditee.id, donnees);
        annulerModification();
        await chargerHotel();
      } else {
        const chambreCreee = await GestionHotelsService.ajouterChambre(hotelId, donnees);
        const hotelActualise = await chargerHotel();
        const chambreActualisee = hotelActualise?.chambres.find(
          (chambre) => chambre.id === chambreCreee.id
        );
        commencerModification(chambreActualisee || chambreCreee);
      }
      setMessage(enEdition
        ? 'Chambre modifiée.'
        : 'Chambre ajoutée. Vous pouvez maintenant ajouter ses photos.');
    } catch (requestError) {
      setFormError(messageErreur(requestError, 'La chambre n’a pas pu être enregistrée.'));
    } finally {
      setSaving(false);
      setConfirmationEnregistrement(false);
    }
  }

  function demanderSuppression(chambre) {
    setChambreASupprimer(chambre);
  }

  async function supprimer() {
    if (!chambreASupprimer) return;
    try {
      setError('');
      await GestionHotelsService.supprimerChambre(hotelId, chambreASupprimer.id);
      setMessage('Chambre supprimée.');
      await chargerHotel();
    } catch (requestError) {
      setError(messageErreur(requestError, 'La chambre n’a pas pu être supprimée.'));
    }
    setChambreASupprimer(null);
  }

  if (loading) return <p className="feedback">Chargement des chambres…</p>;
  if (!hotel) {
    return (
      <main className="page-container">
        <p className="feedback feedback-error" role="alert">{error || 'Hôtel introuvable.'}</p>
        <Link to="/admin">Retour aux hôtels</Link>
      </main>
    );
  }

  return (
    <main className="page-container">
      <Link to="/admin" className="back-link">← Retour aux hôtels</Link>
      <p className="eyebrow">Gestion des chambres</p>
      <h1>{hotel.nom}</h1>
      {error && <p className="feedback feedback-error" role="alert">{error}</p>}
      {message && <p className="feedback feedback-success" role="status">{message}</p>}

      {formulaireOuvert && (
        <Modal
          title={chambreEditee ? `Modifier la chambre ${chambreEditee.numero}` : 'Ajouter une chambre'}
          onClose={annulerModification}
          size="large"
          closeDisabled={saving}
        >
          {formError && <p className="feedback feedback-error" role="alert">{formError}</p>}
          <form className="booking-panel" onSubmit={demanderEnregistrement}>
            {!chambreEditee && <p>Enregistrez la chambre pour pouvoir ajouter ses photos.</p>}
            <div className="form-grid">
              <label>
                Type
                <input name="type" value={formData.type} onChange={modifierChamp} required maxLength={80} />
              </label>
              <label>
                Numéro
                <input name="numero" type="number" min="1" value={formData.numero} onChange={modifierChamp} required />
              </label>
              <label>
                Capacité
                <input name="capacite" type="number" min="1" max="5" step="1" value={formData.capacite} onChange={modifierChamp} required />
              </label>
              <label>
                Tarif par nuit (MAD)
                <input name="tarif_nuit" type="number" min="0" value={formData.tarif_nuit} onChange={modifierChamp} required />
              </label>
            </div>
            <label className="inline-checkbox">
              <input name="estDisponible" type="checkbox" checked={formData.estDisponible} onChange={modifierChamp} />
              Chambre ouverte aux réservations
            </label>
            <div className="button-row">
              <button type="submit" disabled={saving}>{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
              <button type="button" className="button-secondary" disabled={saving} onClick={annulerModification}>
                Annuler
              </button>
            </div>
          </form>
          {chambreEditee && (
            <PhotoGalleryManager
              hotelId={hotel.id}
              roomId={chambreEditee.id}
              initialPhotos={chambreEditee.photos || []}
            />
          )}
          <ConfirmationModal
            open={confirmationEnregistrement}
            title={chambreEditee ? 'Confirmer la modification' : 'Confirmer l’ajout'}
            message={chambreEditee
              ? `Enregistrer les modifications de la chambre ${chambreEditee.numero} ?`
              : 'Ajouter cette chambre à l’hôtel ?'}
            confirmLabel="Enregistrer"
            onConfirm={enregistrer}
            onClose={() => setConfirmationEnregistrement(false)}
          />
        </Modal>
      )}

      <section className="content-section">
        <div className="section-heading">
          <h2>Chambres ({hotel.chambres.length})</h2>
          <button type="button" onClick={ouvrirAjout}>+ Ajouter une chambre</button>
        </div>
        {hotel.chambres.length === 0 ? (
          <p className="feedback">Aucune chambre enregistrée.</p>
        ) : (
          <div className="table-scroll">
            <table className="data-table">
              <thead>
              <tr><th>Photo</th><th>Numéro</th><th>Type</th><th>Capacité</th><th>Tarif / nuit</th><th>État</th><th>Actions</th></tr>
              </thead>
              <tbody>
                {hotel.chambres.map((chambre) => {
                  const photo = chambre.photos?.find((item) => item.is_cover) || chambre.photos?.[0];

                  return (
                    <tr key={chambre.id}>
                      <td>
                        {photo ? (
                          <img className="admin-room-thumbnail" src={GestionHotelsService.getPhotoUrl(photo.path)} alt={`Chambre ${chambre.numero}`} />
                        ) : '—'}
                      </td>
                      <td>{chambre.numero}</td>
                      <td>{chambre.type}</td>
                      <td>{chambre.capacite}</td>
                      <td>{chambre.tarif_nuit} MAD</td>
                      <td>{chambre.estDisponible ? 'Ouverte' : 'Fermée'}</td>
                      <td className="action-cell">
                        <button type="button" onClick={() => commencerModification(chambre)}>Modifier</button>
                        <button type="button" className="button-danger" onClick={() => demanderSuppression(chambre)}>Supprimer</button>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </section>
      <ConfirmationModal
        open={Boolean(chambreASupprimer)}
        title="Supprimer la chambre ?"
        message={`Voulez-vous vraiment supprimer la chambre ${chambreASupprimer?.numero ?? ''} ? Cette action est définitive.`}
        confirmLabel="Supprimer"
        danger
        onConfirm={supprimer}
        onClose={() => setChambreASupprimer(null)}
      />
    </main>
  );
}

export default AdminRooms;
