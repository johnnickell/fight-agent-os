"""Render the in-window live subagent path (TASK-00792)"""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram('Follow subagents in Pi', filename=str(Path(__file__).with_suffix('')), outformat='png',
             show=False, direction='LR', graph_attr={'pad': '0.35', 'fontsize': '18', 'splines': 'polyline'},
             node_attr={'shape': 'box', 'width': '2.5', 'height': '0.8', 'fontsize': '12', 'style': 'rounded', 'fixedsize': 'false', 'labelloc': 'c'},
             edge_attr={'fontsize': '11'}):
    with Cluster('One Pi window and process'):
        stage = Node('Fight stage tool\nrunStage', nodeid='stage')
        engine = Node('Bundled SDK engine\nChild sessions', nodeid='engine')
        roster = Node('FleetList\nArrow keys select a child', nodeid='roster')
        viewer = Node('ConversationViewer\nEsc closes the view', nodeid='viewer')
        result = Node('Coordinator\nStage outcome, not acceptance', nodeid='result')
    stage >> Edge(label='A. Spawn worker', style='dotted') >> engine
    stage >> Edge(label='B. Return outcome', style='dotted') >> result
    engine >> Edge(label='1. Session and status', style='dotted') >> roster
    roster >> Edge(label='2. Open on Enter', style='dotted') >> viewer
    engine >> Edge(label='3. Live session events', style='dotted') >> viewer
