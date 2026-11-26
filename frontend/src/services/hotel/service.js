import Hotel from '../../models/hotel/model';
import api from '../api';

function creerHotel(data) {
  const villeCatalogue = data.ville_catalogue || null;

  return new Hotel(
    data.id,
    data.nom,
    data.address,
    data.description,
    villeCatalogue?.nom || data.ville,
    data.chambres || [],
    data.avis || [],
    data.avis_count,
    villeCatalogue,
    data.ville_id,
    data.distance_monument_km,
    data.photos || []
  );
}

class HotelService {
  async getToutesHotels(includeUnmapped = false) {
    const response = await api.get(includeUnmapped ? '/gerant/hotels' : '/hotels');
    return response.data.map(creerHotel);
  }

  async getHotel(id) {
    const response = await api.get(`/hotels/${id}`);
    return creerHotel(response.data);
  }

  async getHotelAdmin(id) {
    const response = await api.get(`/gerant/hotels/${id}`);
    return creerHotel(response.data);
  }

  async ajouterHotel(hotelData) {
    const response = await api.post('/gerant/hotels', hotelData);
    return response.data;
  }

  async modifierHotel(id, donneesModifiees) {
    const response = await api.put(`/gerant/hotels/${id}`, donneesModifiees);
    return response.data;
  }

  async supprimerHotel(id) {
    const response = await api.delete(`/gerant/hotels/${id}`);
    return response.data;
  }

  getStatistiques(hotels) {
    const totalHotels = hotels.length;
    const totalChambres = hotels.reduce((sum, hotel) => sum + hotel.chambres.length, 0);
    const chambresDisponibles = hotels.reduce(
      (sum, hotel) => sum + hotel.getNombreChambresDisponibles(),
      0
    );
    const villes = {};

    hotels.forEach((hotel) => {
      villes[hotel.ville] = (villes[hotel.ville] || 0) + 1;
    });

    const villePlusRepresentee = Object.keys(villes).reduce(
      (first, next) => (villes[first] > villes[next] ? first : next),
      ''
    );

    return { totalHotels, totalChambres, chambresDisponibles, villePlusRepresentee };
  }

  rechercherHotels(hotels, term) {
    if (!term) return hotels;
    const lowerTerm = term.toLowerCase();
    return hotels.filter((hotel) => (
      hotel.nom.toLowerCase().includes(lowerTerm)
      || hotel.ville.toLowerCase().includes(lowerTerm)
      || hotel.description.toLowerCase().includes(lowerTerm)
    ));
  }

  filterHotelsParVille(hotels, ville) {
    if (!ville) return hotels;
    return hotels.filter((hotel) => hotel.ville.toLowerCase() === ville.toLowerCase());
  }

  filterHotelsParPrix(hotels, prixMax) {
    if (!prixMax) return hotels;
    return hotels.filter((hotel) => hotel.getTarifMoyen() <= prixMax);
  }

  filterHotelsParDisponibilite(hotels, disponible) {
    if (disponible === undefined) return hotels;
    return hotels.filter((hotel) => (
      (hotel.getNombreChambresDisponibles() > 0) === disponible
    ));
  }

  filterHotelsParCapacite(hotels, capacite) {
    if (!capacite) return hotels;
    return hotels.filter((hotel) => hotel.chambres.some((room) => room.capacite >= capacite));
  }

  filterHotelsParType(hotels, type) {
    if (!type) return hotels;
    return hotels.filter((hotel) => hotel.chambres.some((room) => room.type === type));
  }
}

const hotelService = new HotelService();

export default hotelService;
