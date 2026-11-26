import React, { useCallback, useEffect, useState } from 'react';
import GestionReservations from '../../services/GestionReservations';
import GestionHotelsService from '../../services/GestionHotels';
import messageErreur from '../../services/messageErreur';
import ConfirmationModal from '../../components/ConfirmationModal';

function Reservations() {
  const [pagination, setPagination] = useState(null);
  const [page, setPage] = useState(1);
  const [envoyerEmail, setEnvoyerEmail] = useState(false);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [reservationAAnnuler, setReservationAAnnuler] = useState(null);

  const chargerReservations = useCallback(async (pageDemandee = 1) => {
    try {
      setLoading(true);
      setPagination(await GestionReservations.getReservationsAdmin(pageDemandee));
      setPage(pageDemandee);
    } catch (requestError) {
      setError(messageErreur(requestError, 'Impossible de charger les réservations.'));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    chargerReservations(1);
  }, [chargerReservations]);

  async function modifierStatut(reservation, statut) {
    try {
      setError('');
      const result = await GestionReservations.modifierStatut(
        reservation.id,
        statut,
        envoyerEmail
      );
      setMessage(result.message);
      await chargerReservations();
    } catch (requestError) {
      setError(messageErreur(requestError, 'La réservation n’a pas pu être mise à jour.'));
    }
  }

  async function confirmerAnnulation() {
    if (!reservationAAnnuler) return;
    await modifierStatut(reservationAAnnuler, 'annulee');
    setReservationAAnnuler(null);
  }

  function statutPaiement(payment) {
    const labels = {
      en_attente: 'En attente',
      payee_demo: 'Démo (aucun débit réel)',
      payee: 'Statut historique conservé',
      remboursement_a_traiter: 'Statut historique conservé',
      remboursee_demo: 'Démo (aucun remboursement réel)',
      remboursee: 'Statut historique conservé',
    };
    return labels[payment?.payment_status] || 'Sans paiement';
  }

  return (
    <main className="page-container">
      <p className="eyebrow">Administration</p>
      <h1>Gestion des réservations</h1>
      <p>Les montants des réservations ne signifient pas que des fonds ont été encaissés.</p>
      <label className="inline-checkbox">
        <input
          type="checkbox"
          checked={envoyerEmail}
          onChange={(event) => setEnvoyerEmail(event.target.checked)}
        />
        Envoyer un e-mail lors du changement de statut
      </label>
      {error && <p className="feedback feedback-error" role="alert">{error}</p>}
      {message && <p className="feedback feedback-success" role="status">{message}</p>}
      {loading ? (
        <p className="feedback">Chargement…</p>
      ) : (
        <>
          {!pagination?.data?.length ? (
            <p className="feedback">Aucune réservation enregistrée.</p>
          ) : (
            <div className="table-scroll">
              <table className="data-table">
                <thead>
                  <tr>
                    <th>Client</th>
                    <th>Hôtel / chambre</th>
                    <th>Séjour</th>
                    <th>Personnes</th>
                    <th>Montant</th>
                    <th>Paiement</th>
                    <th>Statut</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {pagination.data.map((reservation) => {
                    const hotelCover = reservation.room?.hotel?.photos?.find((photo) => photo.is_cover)
                      || reservation.room?.hotel?.photos?.[0];
                    const roomCover = reservation.room?.photos?.find((photo) => photo.is_cover)
                      || reservation.room?.photos?.[0];

                    return (
                      <tr key={reservation.id}>
                        <td>{reservation.user?.name}<br /><small>{reservation.user?.email}</small></td>
                        <td>
                          {(hotelCover || roomCover) && (
                            <div className="reservation-photo-pair">
                              {hotelCover && <img src={GestionHotelsService.getPhotoUrl(hotelCover.path)} alt={`Hôtel ${reservation.room?.hotel?.nom || ''}`} />}
                              {roomCover && <img src={GestionHotelsService.getPhotoUrl(roomCover.path)} alt={`Chambre ${reservation.room?.numero}`} />}
                            </div>
                          )}
                          {reservation.room?.hotel?.nom}<br /><small>Chambre {reservation.room?.numero} · {reservation.room?.type}</small>
                        </td>
                        <td>{new Date(reservation.date_arrivee).toLocaleDateString('fr-FR')}<br />au {new Date(reservation.date_depart).toLocaleDateString('fr-FR')}</td>
                        <td>{reservation.nombre_personnes}</td>
                        <td>{reservation.prix_total} MAD</td>
                        <td>
                          {reservation.payment?.payment_method === 'en_ligne_demo'
                            ? 'Paiement de démonstration'
                            : 'Mode historique (lecture seule)'}
                          <br />
                          <small>{statutPaiement(reservation.payment)}</small>
                        </td>
                        <td>{reservation.statut === 'confirmee' ? 'Confirmée' : 'Annulée'}</td>
                        <td className="action-cell">
                          {reservation.statut !== 'confirmee' ? (
                            <span>Historique conservé</span>
                          ) : reservation.can_cancel ? (
                            <button
                              type="button"
                              className="button-danger"
                              disabled={loading}
                              onClick={() => setReservationAAnnuler(reservation)}
                            >
                              Annuler
                            </button>
                          ) : (
                            <span>Annulation impossible à partir de la date d’arrivée</span>
                          )}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          )}
          {pagination?.last_page > 1 && (
            <div className="pagination">
              <button type="button" disabled={page <= 1} onClick={() => chargerReservations(page - 1)}>
                Précédent
              </button>
              <span>Page {page} sur {pagination.last_page}</span>
              <button type="button" disabled={page >= pagination.last_page} onClick={() => chargerReservations(page + 1)}>
                Suivant
              </button>
            </div>
          )}
        </>
      )}
      <ConfirmationModal
        open={Boolean(reservationAAnnuler)}
        title="Confirmer l’annulation"
        message={`Annuler la réservation de ${reservationAAnnuler?.user?.name || 'ce client'} pour le séjour du ${reservationAAnnuler?.date_arrivee ? new Date(reservationAAnnuler.date_arrivee).toLocaleDateString('fr-FR') : ''} ? Un éventuel paiement de démonstration sera marqué comme remboursé, sans mouvement financier réel.`}
        confirmLabel="Annuler la réservation"
        danger
        onConfirm={confirmerAnnulation}
        onClose={() => setReservationAAnnuler(null)}
      />
    </main>
  );
}

export default Reservations;
