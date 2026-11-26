import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import GestionAuth from '../../services/Auth';
import GestionHotelsService from '../../services/GestionHotels';
import GestionReservations from '../../services/GestionReservations';
import messageErreur from '../../services/messageErreur';
import ConfirmationModal from '../../components/ConfirmationModal';

function ClientReservations() {
  const [reservations, setReservations] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [reservationAAnnuler, setReservationAAnnuler] = useState(null);

  async function chargerReservations() {
    try {
      setReservations(await GestionReservations.getMesReservations());
    } catch (requestError) {
      setError(messageErreur(requestError, 'Impossible de charger vos réservations.'));
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    if (GestionAuth.isAuthenticated() && GestionAuth.getUser()?.role === 'client') {
      chargerReservations();
    } else {
      setLoading(false);
    }
  }, []);

  async function annuler(reservation) {
    try {
      setError('');
      const response = await GestionReservations.annuler(reservation.id);
      setMessage(response.message);
      await chargerReservations();
    } catch (requestError) {
      setError(messageErreur(requestError, 'La réservation n’a pas pu être annulée.'));
    }
  }

  async function confirmerAnnulation() {
    if (!reservationAAnnuler) return;
    await annuler(reservationAAnnuler);
    setReservationAAnnuler(null);
  }

  if (!GestionAuth.isAuthenticated() || GestionAuth.getUser()?.role !== 'client') {
    return (
      <main className="page-container">
        <h1>Mes réservations</h1>
        <p>Connectez-vous avec un compte client pour consulter vos réservations.</p>
        <Link className="button-link" to="/login">Se connecter</Link>
      </main>
    );
  }

  if (loading) return <p className="feedback">Chargement de vos réservations…</p>;

  return (
    <main className="page-container">
      <p className="eyebrow">Espace client</p>
      <h1>Mes réservations</h1>
      {error && <p className="feedback feedback-error" role="alert">{error}</p>}
      {message && <p className="feedback feedback-success" role="status">{message}</p>}

      {reservations.length === 0 ? (
        <section className="empty-state">
          <h2>Vous n’avez pas encore de réservation</h2>
          <p>Parcourez les hôtels et trouvez une chambre pour votre prochain séjour.</p>
          <Link className="button-link" to="/">Découvrir les hôtels</Link>
        </section>
      ) : (
        <div className="reservation-list">
          {reservations.map((reservation) => {
            const arrival = reservation.date_arrivee.slice(0, 10);
            const cancellable = reservation.can_cancel === true;
            const hotelCover = reservation.room?.hotel?.photos?.find((photo) => photo.is_cover)
              || reservation.room?.hotel?.photos?.[0];
            const roomCover = reservation.room?.photos?.find((photo) => photo.is_cover)
              || reservation.room?.photos?.[0];
            const paymentLabels = {
              en_attente: 'En attente',
              payee_demo: 'Paiement de démonstration (aucun débit réel)',
              payee: 'Statut de paiement historique',
              remboursement_a_traiter: 'Remboursement historique à confirmer',
              remboursee_demo: 'Remboursé (démo)',
              remboursee: 'Remboursement historique',
            };

            return (
              <article className="reservation-card" key={reservation.id}>
                {(hotelCover || roomCover) && (
                  <div className="reservation-photo-pair">
                    {hotelCover && (
                      <img src={GestionHotelsService.getPhotoUrl(hotelCover.path)} alt={`Hôtel ${reservation.room?.hotel?.nom || ''}`} />
                    )}
                    {roomCover && (
                      <img src={GestionHotelsService.getPhotoUrl(roomCover.path)} alt={`Chambre ${reservation.room?.numero}`} />
                    )}
                  </div>
                )}
                <div className="section-heading">
                  <div>
                    <p className="eyebrow">Réservation #{reservation.id}</p>
                    <h2>{reservation.room?.hotel?.nom || 'Hôtel'}</h2>
                  </div>
                  <span className={`status-badge status-${reservation.statut}`}>
                    {reservation.statut === 'confirmee' ? 'Confirmée' : 'Annulée'}
                  </span>
                </div>
                <p>Chambre {reservation.room?.numero} · {reservation.room?.type}</p>
                <p>Du {new Date(arrival).toLocaleDateString('fr-FR')} au {new Date(reservation.date_depart).toLocaleDateString('fr-FR')}</p>
                <p>{reservation.nombre_personnes} voyageur(s) · {reservation.prix_nuit} MAD / nuit · Total : <strong>{reservation.prix_total} MAD</strong></p>
                <p>
                  Paiement : {reservation.payment?.payment_method === 'en_ligne_demo'
                    ? 'Démonstration sans débit réel'
                    : 'Mode de paiement historique (conservé)'}
                  {' · '}
                  {paymentLabels[reservation.payment?.payment_status] || 'En attente'}
                </p>
                {cancellable && (
                  <button type="button" className="button-danger" onClick={() => setReservationAAnnuler(reservation)}>
                    Annuler la réservation
                  </button>
                )}
              </article>
            );
          })}
        </div>
      )}
      <ConfirmationModal
        open={Boolean(reservationAAnnuler)}
        title="Confirmer l’annulation"
        message={`Annuler votre réservation pour le séjour du ${reservationAAnnuler?.date_arrivee ? new Date(reservationAAnnuler.date_arrivee).toLocaleDateString('fr-FR') : ''} ? L’annulation est possible avant l’arrivée; le remboursement éventuel est une opération de démonstration sans mouvement financier réel.`}
        confirmLabel="Annuler la réservation"
        danger
        onConfirm={confirmerAnnulation}
        onClose={() => setReservationAAnnuler(null)}
      />
    </main>
  );
}

export default ClientReservations;
