"""Render the in-window live subagent path (TASK-00792)"""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram('Follow subagents in Pi', filename=str(Path(__file__).with_suffix('')), outformat='png',
             show=False, direction='LR', graph_attr={'pad': '0.35', 'fontsize': '18'},
             node_attr={'shape': 'box', 'width': '2.5', 'height': '0.8', 'fontsize': '12', 'style': 'rounded', 'fixedsize': 'false', 'labelloc': 'c'},
             edge_attr={'fontsize': '11'}):
    with Cluster('One Pi window and process'):
        parent = Node('Coordinator\nAgent or fight_build_stage', nodeid='parent')
        engine = Node('Bundled SDK engine\nOwns the child sessions', nodeid='engine')
        roster = Node('Native subagent list\nArrow keys select a child', nodeid='roster')
        viewer = Node('Conversation viewer\nDisplays that child until Esc', nodeid='viewer')
    evidence = Node('Stage outcomes\nNot acceptance', nodeid='evidence')
    parent >> Edge(label='dispatch') >> engine
    engine >> Edge(label='session and status') >> roster
    roster >> Edge(label='Enter', minlen='2') >> viewer
    engine >> Edge(label='live updates', style='dotted') >> viewer
    engine >> Edge(label='stage results only') >> evidence
