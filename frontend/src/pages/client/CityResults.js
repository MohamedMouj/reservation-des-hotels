import React, { useEffect, useMemo, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import GestionHotelsService from '../../services/GestionHotels';
import messageErreur from '../../services/messageErreur';

function imageVille(path) {
  const relativePath = (path || '').replace(/^\/+/, '');
  const publicUrl = (process.env.PUBLIC_URL || '').replace(/\/$/, '');
  return `${publicUrl}/${relativePath}`;
}

function dateSuivante(date) {
  const nextDate = new Date(`${date}T00:00:00`);
  nextDate.setDate(nextDate.getDate() + 1);
  return [
    nextDate.getFullYear(),
    String(nextDate.getMonth() + 1).padStart(2, '0'),
    String(nextDate.getDate()).padStart(2, '0'),
  ].join('-');
}

function photoCouverture(photos) {
  return photos?.find((photo) => photo.is_cover) || photos?.[0];
}

function CityResults() {
  const { slug } = useParams();
  const [city, setCity] = useState(null);
  const [hotels, setHotels] = useState([]);
  const [roomTypes, setRoomTypes] = useState([]);
  const [filters, setFilters] = useState({
    date_arrivee: '',
    date_depart: '',
    nombre_personnes: '1',
    type: '',
    prix_max: '',
    distance_max: '',
    disponible: false,
  });
  const [loading, setLoading] = useState(true);
  const [searching, setSearching] = useState(false);
  const [error, setError] = useState('');

  async function chargerVille(criteres = {}) {
    const result = await GestionHotelsService.getResultatsVille(slug, criteres);
    setCity(result.ville);
    setHotels(result.hotels);
    return result;
  }

  useEffect(() => {
    let active = true;

    async function initialiser() {
      try {
        const result = await GestionHotelsService.getResultatsVille(slug);
        if (!active) return;
        setCity(result.ville);
        setHotels(result.hotels);
        setRoomTypes([...new Set(result.hotels.flatMap((hotel) => hotel.chambres.map((room) => room.type)))].sort());
        setError('');
      } catch (requestError) {
        if (active) setError(messageErreur(requestError, 'Impossible de charger cette destination.'));
      } finally {
        if (active) setLoading(false);
      }
    }

    initialiser();
    return () => {
      active = false;
    };
  }, [slug]);

  const nombreChambres = useMemo(
    () => hotels.reduce((total, hotel) => total + hotel.chambres.length, 0),
    [hotels]
  );

  function modifierFiltre(event) {
    const { name, value, checked, type } = event.target;
    setFilters((current) => ({ ...current, [name]: type === 'checkbox' ? checked : value }));
  }

  async function rechercher(event) {
    event.preventDefault();
    setError('');

    if (filters.disponible && (!filters.date_arrivee || !filters.date_depart || filters.date_depart <= filters.date_arrivee)) {
      setError('Choisissez une arrivée et un départ valides pour filtrer les chambres disponibles.');
      return;
    }

    const criteres = {
      nombre_personnes: filters.nombre_personnes,
      disponible: filters.disponible ? 1 : 0,
    };
    if (filters.disponible) {
      criteres.date_arrivee = filters.date_arrivee;
      criteres.date_depart = filters.date_depart;
    }
    if (filters.type) criteres.type = filters.type;
    if (filters.prix_max !== '') criteres.prix_max = filters.prix_max;
    if (filters.distance_max !== '') criteres.distance_max = filters.distance_max;

    try {
      setSearching(true);
      const result = await chargerVille(criteres);
      setRoomTypes((current) => current.length
        ? current
        : [...new Set(result.hotels.flatMap((hotel) => hotel.chambres.map((room) => room.type)))].sort());
    } catch (requestError) {
      setError(messageErreur(requestError, 'Impossible de filtrer les hôtels.'));
    } finally {
      setSearching(false);
    }
  }

  if (loading) return <p className="feedback">Chargement de la destination…</p>;
  if (!city) return <main className="page-container"><p className="feedback feedback-error" role="alert">{error || 'Ville introuvable.'}</p></main>;

  return (
    <main className="page-container city-results-page">
      <Link to="/" className="back-link">← Toutes les destinations</Link>
      <section className="city-results-heading">
        <img src={imageVille(city.image_path)} alt="" />
        <div>
          <p className="eyebrow">Destination marocaine</p>
          <h1>{city.nom}</h1>
          <p>Repère : {city.monument_celebre}</p>
        </div>
      </section>

      <form className="search-panel city-filter-panel" onSubmit={rechercher}>
        <label>
          Arrivée
          <input
            type="date"
            name="date_arrivee"
            min={new Date().toISOString().slice(0, 10)}
            value={filters.date_arrivee}
            onChange={(event) => {
              const arrival = event.target.value;
              setFilters((current) => ({
                ...current,
                date_arrivee: arrival,
                date_depart: current.date_depart && current.date_depart <= arrival ? '' : current.date_depart,
              }));
            }}
          />
        </label>
        <label>
          Départ
          <input
            type="date"
            name="date_depart"
            min={filters.date_arrivee ? dateSuivante(filters.date_arrivee) : new Date().toISOString().slice(0, 10)}
            value={filters.date_depart}
            onChange={modifierFiltre}
          />
        </label>
        <label>
          Voyageurs
          <select name="nombre_personnes" value={filters.nombre_personnes} onChange={modifierFiltre}>
            {[1, 2, 3, 4, 5].map((number) => <option key={number} value={number}>{number}</option>)}
          </select>
        </label>
        <label>
          Type de chambre
          <select name="type" value={filters.type} onChange={modifierFiltre}>
            <option value="">Tous les types</option>
            {roomTypes.map((type) => <option key={type} value={type}>{type}</option>)}
          </select>
        </label>
        <label>
          Prix maximal / nuit (MAD)
          <input name="prix_max" type="number" min="0" step="1" value={filters.prix_max} onChange={modifierFiltre} />
        </label>
        <label>
          Distance maximale au repère (km)
          <input name="distance_max" type="number" min="0" step="0.01" value={filters.distance_max} onChange={modifierFiltre} />
        </label>
        <label className="inline-checkbox city-availability-filter">
          <input name="disponible" type="checkbox" checked={filters.disponible} onChange={modifierFiltre} />
          Disponibles pour ces dates
        </label>
        <button type="submit" disabled={searching}>{searching ? 'Recherche…' : 'Filtrer les hôtels'}</button>
      </form>

      {error && <p className="feedback feedback-error" role="alert">{error}</p>}
      <div className="section-heading">
        <div>
          <p className="eyebrow">Résultats de recherche</p>
          <h2>{hotels.length} hôtel(s) · {nombreChambres} chambre(s)</h2>
        </div>
      </div>
      {hotels.length === 0 ? (
        <p className="feedback">Aucun hôtel ne correspond aux filtres choisis.</p>
      ) : (
        <div className="city-hotel-list">
          {hotels.map((hotel) => {
            const hotelCover = photoCouverture(hotel.photos);
            return (
              <article className="city-hotel-card" key={hotel.id}>
                <div className="city-hotel-header">
                  <img
                    src={hotelCover
                      ? GestionHotelsService.getPhotoUrl(hotelCover.path)
                      : imageVille(city.image_path)}
                    alt={`Hôtel ${hotel.nom}`}
                  />
                  <div>
                    <p className="eyebrow">{city.nom}</p>
                    <h2><Link to={`/hotels/${hotel.id}`}>{hotel.nom}</Link></h2>
                    <p>{hotel.address}</p>
                    <p>
                      {hotel.distance_monument_km == null
                        ? 'Distance au repère non renseignée'
                        : `À environ ${hotel.distance_monument_km} km du repère`}
                    </p>
                    <Link to={`/hotels/${hotel.id}`}>Voir l’hôtel et réserver</Link>
                  </div>
                </div>
                <div className="city-room-list">
                  {hotel.chambres.length === 0 ? (
                    <p className="feedback">Aucune chambre ne correspond aux filtres pour cet hôtel.</p>
                  ) : hotel.chambres.map((room) => {
                    const roomCover = photoCouverture(room.photos) || hotelCover;
                    return (
                      <div className="city-room-row" key={room.id}>
                        <img
                          src={roomCover
                            ? GestionHotelsService.getPhotoUrl(roomCover.path)
                            : imageVille(city.image_path)}
                          alt={`Chambre ${room.numero} de ${hotel.nom}`}
                        />
                        <span><strong>{room.type}</strong> · Chambre {room.numero} · jusqu’à {room.capacite} personne(s)</span>
                        <strong>{room.tarif_nuit} MAD / nuit</strong>
                      </div>
                    );
                  })}
                </div>
              </article>
            );
          })}
        </div>
      )}
    </main>
  );
}

export default CityResults;
