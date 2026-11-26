import api from '../api';

class RoomService {
  async rechercherChambresDisponibles(criteres) {
    const response = await api.get('/rooms/availability', { params: criteres });
    return response.data;
  }

  async ajouterChambre(hotelId, chambre) {
    const response = await api.post(`/gerant/hotels/${hotelId}/rooms`, chambre);
    return response.data;
  }

  async modifierChambre(hotelId, chambreId, chambre) {
    const response = await api.put(`/gerant/hotels/${hotelId}/rooms/${chambreId}`, chambre);
    return response.data;
  }

  async supprimerChambre(hotelId, chambreId) {
    const response = await api.delete(`/gerant/hotels/${hotelId}/rooms/${chambreId}`);
    return response.data;
  }
}

const roomService = new RoomService();

export default roomService;
