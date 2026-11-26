import api from '../api';

class ReservationService {
  async getMesReservations() {
    const response = await api.get('/reservations');
    return response.data;
  }

  async reserver(donnees) {
    const response = await api.post('/reservations', donnees);
    return response.data;
  }

  async annuler(id) {
    const response = await api.post(`/reservations/${id}/cancel`);
    return response.data;
  }

  async getReservationsAdmin(page = 1) {
    const response = await api.get('/gerant/reservations', { params: { page } });
    return response.data;
  }

  async modifierStatut(id, statut, envoyerEmail) {
    const response = await api.patch(`/gerant/reservations/${id}`, {
      statut,
      envoyer_email: envoyerEmail,
    });
    return response.data;
  }
}

const reservationService = new ReservationService();

export default reservationService;
