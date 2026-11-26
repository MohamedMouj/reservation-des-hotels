import React, { useEffect, useState } from 'react';
import GestionReservations from '../../services/GestionReservations';
import messageErreur from '../../services/messageErreur';



function Analysis() {
  const [statistiques, setStatistiques] = useState(null);
  const [error, setError] = useState('');

  useEffect(() => {
    async function chargerStatistiques() {
      try {
        setError('');
        setStatistiques(await GestionReservations.getStatistiquesAdmin());
      } catch (requestError) {
        setError(messageErreur(requestError, 'Impossible de charger les statistiques.'));
      }
    }

    chargerStatistiques();
  }, []);

  return (
    <main className="page-container">
      <p className="eyebrow">Administration</p>
      <h1>Analyse de l’activité</h1>
      {error && <p className="feedback feedback-error" role="alert">{error}</p>}
      {!statistiques && !error && (
        <p className="feedback">Chargement des statistiques…</p>
      )}
      {statistiques && (
        <>
          <div className="stats-grid">
            <article className="stat-card">
              <span>Hôtels</span>
              <strong>{statistiques.total_hotels}</strong>
            </article>
            <article className="stat-card">
              <span>Chambres</span>
              <strong>{statistiques.total_chambres}</strong>
            </article>
            <article className="stat-card">
              <span>Clients</span>
              <strong>{statistiques.total_users}</strong>
            </article>
            <article className="stat-card">
              <span>Réservations</span>
              <strong>{statistiques.total_reservations}</strong>
            </article>
            <article className="stat-card">
              <span>Réservations annulées</span>
              <strong>{statistiques.reservations_annulees}</strong>
            </article>
            <article className="stat-card">
              <span>Paiements en attente</span>
              <strong>{statistiques.paiements_en_attente}</strong>
            </article>
          </div>
          <article className="stat-card stat-card-wide">
            <span>Valeur des réservations confirmées (pas nécessairement encaissée)</span>
            <strong>{Number(statistiques.valeur_reservations_actives).toLocaleString('fr-FR')} MAD</strong>
          </article>
        </>
      )}
    </main>
  );
}

export default Analysis;
