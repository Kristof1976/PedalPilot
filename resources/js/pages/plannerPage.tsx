import React from 'react';
import Header from '../components/routePlanner/header';
import FiltersPanelNew from '../components/routePlanner/FiltersPanelNew';
import RouteList from '../components/routePlanner/routeList';
import MapArea from '../components/routePlanner/mapArea';
import { PlannerContext, usePlannerState } from '../hooks/usePlanner';
import '../../css/pages/planner.css';

export default function PlannerPage() {
  const plannerState = usePlannerState();

  return (
    <PlannerContext.Provider value={plannerState}>
      <div className="planner-layout">
        <Header />
        <main className="planner-main">
          <FiltersPanelNew onGenerate={plannerState.generateRoutes} />
          <RouteList />
          <MapArea />
        </main>
      </div>
    </PlannerContext.Provider>
  );
}