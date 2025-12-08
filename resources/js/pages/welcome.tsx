import React from 'react';
import { Link } from '@inertiajs/react';
import '../../css/pages/welcome.css';

export default function Welcome() {
  return (
    <div className="welcome-container">
      <h1 className="welcome-title">🚴 Pedal Pilot</h1>
      <p className="welcome-subtitle">
        Welkom bij je intelligente fietsroute planner
      </p>
      <Link href="/planner" className="welcome-cta">
        Start de planner
      </Link>
    </div>
  );
}